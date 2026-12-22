<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\GetLocationInventory\GetLocationInventory;
use Logistics\Warehouse\Application\Query\GetLocationInventory\GetLocationInventoryHandler;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSku;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSkuHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAt;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAtHandler;
use Logistics\Warehouse\Application\Query\ListLocationsByNode\ListLocationsByNode;
use Logistics\Warehouse\Application\Query\ListLocationsByNode\ListLocationsByNodeHandler;
use Logistics\Warehouse\Application\ReadModel\LocationInventoryView;
use Logistics\Warehouse\Application\ReadModel\LocationView;
use Logistics\Warehouse\Application\ReadModel\PickLocationView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

const WH_READ_NODE = '0190a0b0-0000-7000-8000-0000000000aa';
const WH_READ_LOC = '0190a0b0-0000-7000-8000-0000000000e1';

/**
 * Lado de lectura falso con filas configurables para los handlers de lectura que aún no tenían cobertura.
 * Las claves siguen el contrato de WarehouseQueryStore.
 *
 * @param list<array<string, mixed>>                                             $locations
 * @param list<array<string, mixed>>                                             $inventory
 * @param list<array<string, mixed>>                                             $pickPlan
 * @param array{layout: ?array<string, mixed>, bins: list<array<string, mixed>>} $layoutAt
 */
function whReadStore(array $locations = [], array $inventory = [], array $pickPlan = [], array $layoutAt = ['layout' => null, 'bins' => []]): WarehouseQueryStore
{
    return new class($locations, $inventory, $pickPlan, $layoutAt) implements WarehouseQueryStore
    {
        /**
         * @param list<array<string, mixed>>                                             $locations
         * @param list<array<string, mixed>>                                             $inventory
         * @param list<array<string, mixed>>                                             $pickPlan
         * @param array{layout: ?array<string, mixed>, bins: list<array<string, mixed>>} $layoutAt
         */
        public function __construct(
            private array $locations,
            private array $inventory,
            private array $pickPlan,
            private array $layoutAt,
        ) {}

        public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
        {
            return $this->locations;
        }

        public function locationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function countLocationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true): int
        {
            return 0;
        }

        public function inventoryByLocation(string $locationId): array
        {
            return $this->inventory;
        }

        public function pickPlanForSku(string $sku, ?string $nodeId = null, int $limit = 100, int $offset = 0): array
        {
            return $this->pickPlan;
        }

        public function resolveBarcode(string $barcode): ?string
        {
            return null;
        }

        public function cycleCounts(?string $nodeId = null, ?string $sku = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function physicalOnHandByNode(string $nodeId, int $limit = 1000, ?string $afterSku = null): array
        {
            return [];
        }

        public function warehouseLayout(string $nodeId): array
        {
            return ['layout' => null, 'bins' => []];
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return $this->layoutAt;
        }
    };
}

it('GetLocationInventory devuelve lista vacía cuando la ubicación no tiene stock', function (): void {
    $views = (new GetLocationInventoryHandler(whReadStore()))->handle(new GetLocationInventory(WH_READ_LOC));

    expect($views)->toBe([]);
});

it('GetLocationInventory mapea las filas a LocationInventoryView', function (): void {
    $store = whReadStore(inventory: [
        ['location_id' => WH_READ_LOC, 'code' => 'A-01-03-B', 'sku' => 'SKU-1', 'quantity' => 12],
    ]);

    /** @var list<LocationInventoryView> $views */
    $views = (new GetLocationInventoryHandler($store))->handle(new GetLocationInventory(WH_READ_LOC));

    expect($views)->toHaveCount(1)
        ->and($views[0])->toBeInstanceOf(LocationInventoryView::class)
        ->and($views[0]->sku)->toBe('SKU-1')
        ->and($views[0]->quantity)->toBe(12);
});

it('GetPickPlanForSku mapea el plan a PickLocationView con el disponible', function (): void {
    $store = whReadStore(pickPlan: [
        [
            'location_id' => WH_READ_LOC, 'node_id' => WH_READ_NODE, 'code' => 'A-01-03-B', 'sku' => 'SKU-1',
            'lot' => null, 'serial' => null, 'expires_at' => null, 'quantity' => 10, 'reserved' => 4, 'available' => 6,
        ],
    ]);

    /** @var list<PickLocationView> $views */
    $views = (new GetPickPlanForSkuHandler($store))->handle(new GetPickPlanForSku('SKU-1', WH_READ_NODE));

    expect($views)->toHaveCount(1)
        ->and($views[0])->toBeInstanceOf(PickLocationView::class)
        ->and($views[0]->available)->toBe(6)
        ->and($views[0]->quantity)->toBe(10);
});

it('GetPickPlanForSku devuelve lista vacía sin disponibilidad', function (): void {
    $views = (new GetPickPlanForSkuHandler(whReadStore()))->handle(new GetPickPlanForSku('SKU-9'));

    expect($views)->toBe([]);
});

it('ListLocationsByNode mapea las ubicaciones del nodo a LocationView', function (): void {
    $store = whReadStore(locations: [
        [
            'id' => WH_READ_LOC, 'node_id' => WH_READ_NODE, 'code' => 'A-01-03-B', 'zone' => 'A',
            'aisle' => '01', 'rack' => '03', 'bin' => 'B', 'active' => true,
        ],
    ]);

    /** @var list<LocationView> $views */
    $views = (new ListLocationsByNodeHandler($store))->handle(new ListLocationsByNode(WH_READ_NODE, activeOnly: true));

    expect($views)->toHaveCount(1)
        ->and($views[0])->toBeInstanceOf(LocationView::class)
        ->and($views[0]->code)->toBe('A-01-03-B')
        ->and($views[0]->active)->toBeTrue();
});

it('ListLocationsByNode devuelve lista vacía para un nodo sin ubicaciones', function (): void {
    $views = (new ListLocationsByNodeHandler(whReadStore()))->handle(new ListLocationsByNode(WH_READ_NODE));

    expect($views)->toBe([]);
});

it('GetWarehouseLayoutAt reconstruye la envolvente del nodo sin bins', function (): void {
    $store = whReadStore(layoutAt: [
        'layout' => [
            'node_id' => WH_READ_NODE, 'width' => 40.0, 'depth' => 25.0, 'height' => 8.0, 'exit_x' => 0.0, 'exit_y' => 0.0,
        ],
        'bins' => [],
    ]);

    $view = (new GetWarehouseLayoutAtHandler($store))->handle(new GetWarehouseLayoutAt(WH_READ_NODE, '2026-12-01T00:00:00+00:00'));

    expect($view)->toBeInstanceOf(WarehouseLayoutView::class)
        ->and($view->nodeId)->toBe(WH_READ_NODE)
        ->and($view->envelope)->toBe([
            'width' => 40.0,
            'depth' => 25.0,
            'height' => 8.0,
            'exit_x' => 0.0,
            'exit_y' => 0.0,
        ])
        ->and($view->bins)->toBe([]);
});

it('GetWarehouseLayoutAt devuelve envolvente nula cuando el nodo no tiene layout', function (): void {
    $view = (new GetWarehouseLayoutAtHandler(whReadStore()))->handle(new GetWarehouseLayoutAt(WH_READ_NODE, '2026-12-01T00:00:00+00:00'));

    expect($view->envelope)->toBeNull()
        ->and($view->bins)->toBe([]);
});
