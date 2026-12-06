<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayout;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Throwable;

/**
 * Gemelo digital 3D del almacén (OLA VI, F11.4): un visor Three.js CLIENTE-SIDE dentro del admin Filament
 * (decisión 6 del roadmap: el visor vive en el admin, por fluidez). Pinta la ENVOLVENTE del nodo y cada
 * bin desde sus COORDENADAS configurables (no CAD pesado), coloreado por ocupación, y RESALTA el bin donde
 * está un producto buscado por SKU.
 *
 * Arquitectura: TODAS las lecturas salen del lado CQRS (QueryBus → GetWarehouseLayout / GetLocationsForSku
 * → ReadModels), nunca de Eloquent ni del dominio directo; el único DB directo es la lista de nodos del WMS
 * para el selector (lectura cross-context tolerante, igual que otras páginas del admin). El render 3D es
 * 100% en el navegador con Three.js SELF-HOST (CERO CDN). Nada de UUID a la vista: el nodo se muestra por
 * NOMBRE (WarehouseNodeNames); el producto, por nombre + SKU donde se muestre. Texto visible en inglés
 * (regla 5); comentarios en español (regla 6). Grupo de navegación: Network.
 */
final class Warehouse3DTwin extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cube-transparent';

    protected string $view = 'filament.pages.warehouse-3d-twin';

    /** Nodo seleccionado (UUID interno; a la vista siempre va su nombre). Lo fija el selector por Livewire. */
    public ?string $nodeId = null;

    public static function getNavigationGroup(): string
    {
        return __('Network');
    }

    public static function getNavigationSort(): int
    {
        // Junto al resto de páginas de warehouse (cycle count = 32); el visor 3D cierra el grupo.
        return 34;
    }

    public static function getNavigationLabel(): string
    {
        return __('Warehouse 3D twin');
    }

    public function getTitle(): string
    {
        return __('Warehouse 3D twin');
    }

    /**
     * Fija el nodo por defecto al montar: el primero de los nodos con layout (o cualquiera del WMS). Se
     * ejecuta una vez; luego el selector lo cambia por Livewire.
     */
    public function mount(): void
    {
        if ($this->nodeId === null || $this->nodeId === '') {
            $this->nodeId = array_key_first($this->nodeOptions());
        }
    }

    /**
     * Opciones id→nombre para el selector de nodo (NUNCA UUID a la vista). Lista los nodos que tienen
     * ubicaciones registradas en el WMS; si no hubiera ninguno, cae a todos los nodos de la red. Ordenado
     * por nombre. Tolerante: mapa vacío si las tablas no existen todavía.
     *
     * @return array<string, string>
     */
    public function nodeOptions(): array
    {
        $names = WarehouseNodeNames::map();

        try {
            /** @var list<string> $withLocations */
            $withLocations = DB::table('warehouse_locations')
                ->select('node_id')
                ->distinct()
                ->pluck('node_id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();
        } catch (Throwable) {
            $withLocations = [];
        }

        // Solo nodos que tienen ubicaciones (si los hay); si no, todos los del WMS.
        $options = [];
        if ($withLocations !== []) {
            foreach ($withLocations as $id) {
                $options[$id] = $names[$id] ?? __('Unknown node');
            }
        } else {
            $options = $names;
        }

        // Orden estable por nombre legible (nunca por UUID).
        asort($options);

        return $options;
    }

    /**
     * Layout espacial del nodo (envolvente + bins con coordenadas, capacidad y ocupación) como primitivos,
     * listo para el visor 3D. Lo vuelve a pedir el navegador al cambiar de nodo (`$wire.layout(id)`).
     * Tolerante: layout vacío si la lectura falla.
     *
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function layout(string $nodeId): array
    {
        if (trim($nodeId) === '') {
            return ['node_id' => '', 'envelope' => null, 'bins' => []];
        }

        try {
            /** @var WarehouseLayoutView $view */
            $view = app(QueryBus::class)->ask(new GetWarehouseLayout($nodeId));

            return $view->toArray();
        } catch (Throwable) {
            return ['node_id' => $nodeId, 'envelope' => null, 'bins' => []];
        }
    }

    /**
     * Ubicaciones (bins) donde está un SKU CON stock en el nodo dado, para que el visor RESALTE esos bins.
     * Devuelve primitivos mínimos: `location_id` (para cruzar con los bins del layout), `code`, `path_label`
     * y la cantidad. Lo llama el navegador al buscar (`$wire.locateSku(nodeId, sku)`). Tolerante: lista
     * vacía si no hay stock o la lectura falla.
     *
     * @return list<array{location_id: string, code: string, path_label: string, quantity: int}>
     */
    public function locateSku(string $nodeId, string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '' || trim($nodeId) === '') {
            return [];
        }

        try {
            /** @var list<SkuLocationView> $views */
            $views = app(QueryBus::class)->ask(new GetLocationsForSku(
                sku: $sku,
                nodeId: $nodeId,
                withStockOnly: true,
                limit: 200,
                offset: 0,
            ));
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (SkuLocationView $view): array => [
            'location_id' => $view->locationId,
            'code' => $view->code,
            'path_label' => $view->pathLabel,
            'quantity' => $view->quantity,
        ], $views);
    }

    /**
     * Datos del primer pintado: opciones del selector, nodo elegido y su layout inicial. El navegador
     * refresca el layout al cambiar de nodo.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $nodeId = $this->nodeId ?? '';

        return [
            'nodeOptions' => $this->nodeOptions(),
            'nodeId' => $nodeId,
            'initialLayout' => $nodeId !== '' ? $this->layout($nodeId) : ['node_id' => '', 'envelope' => null, 'bins' => []],
        ];
    }
}
