<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCounts;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCountsHandler;
use Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode\ListPhysicalOnHandByNode;
use Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode\ListPhysicalOnHandByNodeHandler;
use Logistics\Warehouse\Application\ReadModel\CycleCountView;
use Logistics\Warehouse\Application\ReadModel\PhysicalOnHandView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

const PHYSREADTEST_ID = '0190a0b0-0000-7000-8000-0000000000aa';

/**
 * Lado de lectura falso con filas predefinidas para aseverar el SHAPE de los ReadModels (CONTRATO con el
 * coordinador), sin tocar la base.
 *
 * @param list<array{sku: string, physical_qty: int, reserved: int}>                                                                                                                                  $onHand
 * @param list<array{id: string, node_id: string, location_id: string, code: ?string, sku: string, system_quantity: int, counted_quantity: int, delta: int, counted_by: ?string, counted_at: string}> $counts
 */
function readFakeStore(array $onHand = [], array $counts = []): WarehouseQueryStore
{
    return new class($onHand, $counts) implements WarehouseQueryStore
    {
        /**
         * @param list<array{sku: string, physical_qty: int, reserved: int}>                                                                                                                                  $onHand
         * @param list<array{id: string, node_id: string, location_id: string, code: ?string, sku: string, system_quantity: int, counted_quantity: int, delta: int, counted_by: ?string, counted_at: string}> $counts
         */
        public function __construct(private array $onHand, private array $counts) {}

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
            return $this->counts;
        }

        public function physicalOnHandByNode(string $nodeId, int $limit = 1000, ?string $afterSku = null): array
        {
            return $this->onHand;
        }

        public function warehouseLayout(string $nodeId): array
        {
            return ['layout' => null, 'bins' => []];
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return ['layout' => null, 'bins' => []];
        }
    };
}

it('ListPhysicalOnHandByNode mapea a PhysicalOnHandView con el disponible derivado', function (): void {
    $store = readFakeStore([
        ['sku' => 'SKU-1', 'physical_qty' => 30, 'reserved' => 4],
        ['sku' => 'SKU-2', 'physical_qty' => 10, 'reserved' => 0],
    ]);

    /** @var list<PhysicalOnHandView> $views */
    $views = (new ListPhysicalOnHandByNodeHandler($store))->handle(new ListPhysicalOnHandByNode(PHYSREADTEST_ID));

    expect($views)->toHaveCount(2)
        ->and($views[0])->toBeInstanceOf(PhysicalOnHandView::class)
        ->and($views[0]->available())->toBe(26)
        ->and($views[0]->toArray())->toBe([
            'sku' => 'SKU-1',
            'physical_qty' => 30,
            'reserved' => 4,
            'available' => 26,
        ]);
});

it('ListCycleCounts mapea a CycleCountView con el código de la ubicación', function (): void {
    $store = readFakeStore(counts: [
        [
            'id' => '0190a0b0-0000-7000-8000-0000000000c1',
            'node_id' => PHYSREADTEST_ID,
            'location_id' => '0190a0b0-0000-7000-8000-0000000000e1',
            'code' => 'A-01-03-B',
            'sku' => 'SKU-1',
            'system_quantity' => 10,
            'counted_quantity' => 8,
            'delta' => -2,
            'counted_by' => 'operator@dismac.test',
            'counted_at' => '2026-12-02T10:00:00+00:00',
        ],
    ]);

    /** @var list<CycleCountView> $views */
    $views = (new ListCycleCountsHandler($store))->handle(new ListCycleCounts(nodeId: PHYSREADTEST_ID));

    expect($views)->toHaveCount(1)
        ->and($views[0]->locationCode)->toBe('A-01-03-B')
        ->and($views[0]->delta)->toBe(-2)
        ->and($views[0]->toArray()['location_code'])->toBe('A-01-03-B');
});

it('CycleCountView tolera un código de ubicación nulo', function (): void {
    $view = CycleCountView::fromRow([
        'id' => '0190a0b0-0000-7000-8000-0000000000c2',
        'node_id' => PHYSREADTEST_ID,
        'location_id' => '0190a0b0-0000-7000-8000-0000000000e2',
        'code' => null,
        'sku' => 'SKU-7',
        'system_quantity' => 0,
        'counted_quantity' => 0,
        'delta' => 0,
        'counted_by' => null,
        'counted_at' => '2026-12-02T11:00:00+00:00',
    ]);

    expect($view->locationCode)->toBe('')
        ->and($view->countedBy)->toBeNull();
});
