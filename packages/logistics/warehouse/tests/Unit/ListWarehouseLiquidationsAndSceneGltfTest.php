<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf\GetWarehouseSceneGltf;
use Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf\GetWarehouseSceneGltfHandler;
use Logistics\Warehouse\Application\Query\ListWarehouseLiquidations\ListWarehouseLiquidations;
use Logistics\Warehouse\Application\Query\ListWarehouseLiquidations\ListWarehouseLiquidationsHandler;
use Logistics\Warehouse\Application\Query\Scene\WarehouseSceneGltfView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationView;
use Logistics\Warehouse\Domain\Contract\LiquidationQueryStore;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

// sceneLayout() vive en WarehouseSceneBuilderTest (mismo proceso Pest).

/**
 * Lado de lectura de liquidaciones falso con filas configurables.
 *
 * @param list<array<string, mixed>> $rows
 */
function liquidationQueryStore(array $rows = []): LiquidationQueryStore
{
    return new class($rows) implements LiquidationQueryStore
    {
        /** @param list<array<string, mixed>> $rows */
        public function __construct(private array $rows) {}

        public function liquidations(?string $nodeId = null, int $limit = 100, int $offset = 0): array
        {
            return $this->rows;
        }

        public function liquidation(string $liquidationId): ?array
        {
            return $this->rows[0] ?? null;
        }

        public function reentriesForLiquidation(string $liquidationId): array
        {
            return [];
        }
    };
}

it('ListWarehouseLiquidations devuelve lista vacía sin liquidaciones', function (): void {
    $views = (new ListWarehouseLiquidationsHandler(liquidationQueryStore()))->handle(new ListWarehouseLiquidations);

    expect($views)->toBe([]);
});

it('ListWarehouseLiquidations mapea las filas a WarehouseLiquidationView', function (): void {
    $store = liquidationQueryStore([
        [
            'id' => '0190a0b0-0000-7000-8000-0000000000d1',
            'node_id' => '0190a0b0-0000-7000-8000-0000000000aa',
            'reference' => 'LIQ-2026-12',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'status' => 'open',
            'item_count' => 2,
            'total_value_cents' => 18000,
            'currency' => 'BOB',
            'confirmed_at' => null,
        ],
    ]);

    /** @var list<WarehouseLiquidationView> $views */
    $views = (new ListWarehouseLiquidationsHandler($store))->handle(new ListWarehouseLiquidations(nodeId: '0190a0b0-0000-7000-8000-0000000000aa'));

    expect($views)->toHaveCount(1)
        ->and($views[0])->toBeInstanceOf(WarehouseLiquidationView::class)
        ->and($views[0]->reference)->toBe('LIQ-2026-12')
        ->and($views[0]->totalValueCents)->toBe(18000)
        ->and($views[0]->confirmedAt)->toBeNull();
});

it('GetWarehouseSceneGltf serializa la escena del nodo a un documento glTF con stats', function (): void {
    $store = new class implements WarehouseQueryStore
    {
        public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function locationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function countLocationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true): int
        {
            return 0;
        }

        public function warehouseLayout(string $nodeId): array
        {
            return sceneLayout();
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return sceneLayout();
        }

        public function inventoryByLocation(string $locationId): array
        {
            return [];
        }

        public function pickPlanForSku(string $sku, ?string $nodeId = null, int $limit = 100, int $offset = 0): array
        {
            return [];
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
    };

    $view = (new GetWarehouseSceneGltfHandler($store))->handle(new GetWarehouseSceneGltf('n1', 'occupancy', 10.0));

    expect($view)->toBeInstanceOf(WarehouseSceneGltfView::class)
        ->and($view->gltf)->toHaveKey('asset')
        ->and($view->stats)->toHaveKeys(['nodes', 'materials', 'truncated'])
        ->and($view->stats['nodes'])->toBeGreaterThan(0);
});

it('GetWarehouseSceneGltf tolera un nodo sin layout (escena vacía)', function (): void {
    $store = new class implements WarehouseQueryStore
    {
        public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function locationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function countLocationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true): int
        {
            return 0;
        }

        public function warehouseLayout(string $nodeId): array
        {
            return ['layout' => null, 'bins' => []];
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return ['layout' => null, 'bins' => []];
        }

        public function inventoryByLocation(string $locationId): array
        {
            return [];
        }

        public function pickPlanForSku(string $sku, ?string $nodeId = null, int $limit = 100, int $offset = 0): array
        {
            return [];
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
    };

    $view = (new GetWarehouseSceneGltfHandler($store))->handle(new GetWarehouseSceneGltf('n1', 'occupancy', 10.0));

    expect($view)->toBeInstanceOf(WarehouseSceneGltfView::class)
        ->and($view->gltf)->toHaveKey('asset');
});
