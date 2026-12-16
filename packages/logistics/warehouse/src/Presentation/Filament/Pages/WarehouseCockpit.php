<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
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
    use WarehouseKeeperOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected string $view = 'logistics-warehouse::filament.pages.warehouse-cockpit';

    /** Nodo seleccionado (id). Cadena vacía = todos los nodos (vista agregada). Nunca se muestra el id. */
    public string $nodeId = '';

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
     * Datos de la vista: el selector de nodo (por nombre), el nodo elegido y sus métricas de salud.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $nodeId = trim($this->nodeId);
        $scope = $nodeId !== '' ? $nodeId : null;

        $metrics = (new WarehouseHealthReport)->metrics($scope);

        return [
            'nodes' => WarehouseNodeNames::map(),
            'selectedNodeId' => $nodeId,
            'selectedNodeLabel' => $scope !== null ? WarehouseNodeNames::label($scope) : __('All nodes'),
            'metrics' => $metrics,
        ];
    }
}
