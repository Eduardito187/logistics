<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Pages\Page;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Logistics\Warehouse\Presentation\Support\WarehouseBinMetrics;
use Logistics\Warehouse\Presentation\Support\WarehouseHealthReport;

/**
 * Cockpit de almacén (grupo «Move goods»): sala de operaciones del WMS, al estilo de la Torre de Control.
 * Muestra la SALUD del nodo derivada de los read models reales (ocupación, bins sin geometría, SKUs sin
 * código, reservas vivas/colgadas, bins sobre capacidad, antigüedad media del stock) y destaca lo que pide
 * acción de un almacenero. No es un CRUD: es inteligencia derivada, de solo lectura.
 *
 * Alcance: {@see WarehouseKeeperOnly} (oficina + almacenero ven; la escritura de inventario se gatea en las
 * páginas/recursos que la hacen). Sin UUID a la vista: el nodo se elige y se muestra por su NOMBRE. Texto
 * visible en inglés (regla 5); comentarios en español (regla 6). Solo presentación: lee por
 * {@see WarehouseHealthReport} (tolerante), no toca dominio ni infraestructura directamente.
 */
final class WarehouseCockpit extends Page
{
    use TuckedUnderHub;
    use WarehouseKeeperOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected string $view = 'logistics-warehouse::filament.pages.warehouse-cockpit';

    /** Nodo seleccionado (id). Cadena vacía = todos los nodos (vista agregada). Nunca se muestra el id. */
    public string $nodeId = '';

    /**
     * Señal de "necesita atención" expandida en el drilldown inline, o null si ninguna. Debe ser una de las
     * claves de {@see self::ATTENTION_SIGNALS}; cualquier otro valor se ignora (no se expande nada).
     */
    public ?string $openSignal = null;

    /** Claves de señal válidas para el drilldown (contrato con {@see WarehouseBinMetrics::attentionDrilldown}). */
    private const array ATTENTION_SIGNALS = ['dangling', 'over_capacity', 'missing_barcode', 'missing_geometry', 'discrepancy'];

    // Fuera del menú lateral (rediseño: solo hubs en la barra): su casa es la tarjeta «Warehouse control» del
    // hub «Warehouse». Sigue accesible desde ahí y por el buscador ⌘K.
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationSort(): int
    {
        return 29;
    }

    public static function getNavigationLabel(): string
    {
        return __('Warehouse cockpit');
    }

    public function getTitle(): string
    {
        return __('Warehouse cockpit');
    }

    /**
     * Expande/colapsa una señal del drilldown (toggle). Un valor desconocido colapsa todo (defensa: el valor
     * llega del cliente). Volver a tocar la señal abierta la cierra; tocar otra cambia el foco.
     */
    public function toggleSignal(string $signal): void
    {
        if (!in_array($signal, self::ATTENTION_SIGNALS, true)) {
            $this->openSignal = null;

            return;
        }

        $this->openSignal = $this->openSignal === $signal ? null : $signal;
    }

    /** Al cambiar de nodo, colapsa el drilldown: la lista abierta era de otro nodo y ya no aplica. */
    public function updatedNodeId(): void
    {
        $this->openSignal = null;
    }

    /**
     * Datos de la vista: el selector de nodo (por nombre), el nodo elegido, sus métricas de salud, la lista de
     * señales que piden atención (clickeables) y, si hay una expandida, los bins/SKU ofensores de esa señal.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $nodeId = trim($this->nodeId);
        $scope = $nodeId !== '' ? $nodeId : null;

        $metrics = (new WarehouseHealthReport)->metrics($scope);

        // Señales que piden acción, con su clave estable para el drilldown. Solo aparecen las que tienen conteo.
        $attention = array_values(array_filter([
            $metrics['dangling_reservations'] > 0 ? ['key' => 'dangling', 'label' => __('Dangling reservations (reserved beyond on hand)'), 'count' => $metrics['dangling_reservations'], 'tone' => 'danger'] : null,
            $metrics['over_capacity_bins'] > 0 ? ['key' => 'over_capacity', 'label' => __('Bins over volume capacity'), 'count' => $metrics['over_capacity_bins'], 'tone' => 'danger'] : null,
            $metrics['skus_without_barcode'] > 0 ? ['key' => 'missing_barcode', 'label' => __('SKUs on hand without a barcode mapping'), 'count' => $metrics['skus_without_barcode'], 'tone' => 'warning'] : null,
            $metrics['bins_without_geometry'] > 0 ? ['key' => 'missing_geometry', 'label' => __('Active bins missing 3D geometry'), 'count' => $metrics['bins_without_geometry'], 'tone' => 'warning'] : null,
            $metrics['count_discrepancies'] > 0 ? ['key' => 'discrepancy', 'label' => __('Cycle counts with a large discrepancy (30d)'), 'count' => $metrics['count_discrepancies'], 'tone' => 'warning'] : null,
        ]));

        // Drilldown SOLO para la señal expandida: cálculo diferido (nada que mostrar → no se consulta nada).
        $drilldownItems = [];
        if ($this->openSignal !== null && in_array($this->openSignal, self::ATTENTION_SIGNALS, true)) {
            $drilldown = (new WarehouseBinMetrics)->attentionDrilldown($scope);
            foreach ($drilldown as $signal => $items) {
                if ($signal === $this->openSignal) {
                    $drilldownItems = $items;
                    break;
                }
            }
        }

        return [
            'nodes' => WarehouseNodeNames::map(),
            'selectedNodeId' => $nodeId,
            'selectedNodeLabel' => $scope !== null ? WarehouseNodeNames::label($scope) : __('All nodes'),
            'metrics' => $metrics,
            'attention' => $attention,
            'openSignal' => $this->openSignal,
            'drilldownItems' => $drilldownItems,
        ];
    }
}
