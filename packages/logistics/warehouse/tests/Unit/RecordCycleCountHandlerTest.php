<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCountHandler;
use Logistics\Warehouse\Domain\Contract\CycleCountRepository;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\CycleCount;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseActiveLocation() y warehouseLocationRepoReturning() viven en LocateProductHandlerTest; los clocks
// y el outbox falsos en CreateLocationHandlerTest (mismo proceso Pest). WAREHOUSE_LOC_ID también.

const CYCLE_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

/**
 * Repo de inventario que captura los movimientos (para aseverar delta y motivo del conteo).
 *
 * @return LocationStockRepository&object{saves: int, movements: list<StockMovement>}
 */
function cycleStockRepo(?LocationStock $existing = null): LocationStockRepository
{
    return new class($existing) implements LocationStockRepository
    {
        public int $saves = 0;

        /** @var list<StockMovement> */
        public array $movements = [];

        public function __construct(private ?LocationStock $existing) {}

        public function nextIdentity(): LocationStockId
        {
            return LocationStockId::generate();
        }

        public function save(LocationStock $stock): void
        {
            $this->saves++;
        }

        public function findById(LocationStockId $id): ?LocationStock
        {
            return null;
        }

        public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock
        {
            return $this->existing;
        }

        public function findByLocationSkuLotSerial(WarehouseLocationId $locationId, string $sku, ?string $lot, ?string $serial): ?LocationStock
        {
            return $this->existing;
        }

        public function appendMovement(StockMovement $movement): void
        {
            $this->movements[] = $movement;
        }
    };
}

/**
 * Repo de conteos que captura lo guardado (para aseverar el historial).
 *
 * @return CycleCountRepository&object{saved: list<CycleCount>}
 */
function cycleCountRepo(): CycleCountRepository
{
    return new class implements CycleCountRepository
    {
        /** @var list<CycleCount> */
        public array $saved = [];

        public function nextIdentity(): CycleCountId
        {
            return CycleCountId::generate();
        }

        public function save(CycleCount $cycleCount): void
        {
            $this->saved[] = $cycleCount;
        }

        public function findById(CycleCountId $id): ?CycleCount
        {
            return null;
        }
    };
}

function cycleExistingStock(int $quantity): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString(WAREHOUSE_LOC_ID),
        CYCLE_NODE,
        'SKU-1',
        $quantity,
    );
    $stock->releaseEvents();

    return $stock;
}

function cycleHandler(LocationStockRepository $stock, CycleCountRepository $counts, object $outbox): RecordCycleCountHandler
{
    return new RecordCycleCountHandler(
        warehouseLocationRepoReturning(warehouseActiveLocation()),
        $stock,
        $counts,
        new RecordDomainEvents($outbox, warehouseHandlerClock()),
        warehouseHandlerClock(),
    );
}

it('con delta positivo ajusta el stock y registra el conteo', function (): void {
    $stock = cycleStockRepo(cycleExistingStock(10));
    $counts = cycleCountRepo();
    $outbox = warehouseHandlerOutbox();

    cycleHandler($stock, $counts, $outbox)->handle(new RecordCycleCount(WAREHOUSE_LOC_ID, 'SKU-1', 15, 'operator@dismac.test'));

    expect($stock->saves)->toBe(1)
        ->and($stock->movements)->toHaveCount(1)
        ->and($stock->movements[0]->delta)->toBe(5)
        ->and($stock->movements[0]->reason)->toBe('cycle count')
        ->and($counts->saved)->toHaveCount(1)
        ->and($counts->saved[0]->delta())->toBe(5)
        ->and($counts->saved[0]->systemQuantity())->toBe(10)
        ->and($counts->saved[0]->countedBy())->toBe('operator@dismac.test')
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_inventory_adjusted')
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.cycle_count_recorded');
});

it('con delta negativo ajusta hacia abajo', function (): void {
    $stock = cycleStockRepo(cycleExistingStock(10));
    $counts = cycleCountRepo();

    cycleHandler($stock, $counts, warehouseHandlerOutbox())->handle(new RecordCycleCount(WAREHOUSE_LOC_ID, 'SKU-1', 7));

    expect($stock->movements)->toHaveCount(1)
        ->and($stock->movements[0]->delta)->toBe(-3)
        ->and($counts->saved[0]->delta())->toBe(-3);
});

it('con delta cero NO ajusta pero SIEMPRE registra el conteo', function (): void {
    $stock = cycleStockRepo(cycleExistingStock(10));
    $counts = cycleCountRepo();
    $outbox = warehouseHandlerOutbox();

    cycleHandler($stock, $counts, $outbox)->handle(new RecordCycleCount(WAREHOUSE_LOC_ID, 'SKU-1', 10));

    expect($stock->saves)->toBe(0)
        ->and($stock->movements)->toHaveCount(0)
        ->and($counts->saved)->toHaveCount(1)
        ->and($counts->saved[0]->delta())->toBe(0)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.cycle_count_recorded');
});

it('cuenta un SKU no ubicado (sistema 0) y lo da de alta', function (): void {
    $stock = cycleStockRepo(null);
    $counts = cycleCountRepo();
    $outbox = warehouseHandlerOutbox();

    cycleHandler($stock, $counts, $outbox)->handle(new RecordCycleCount(WAREHOUSE_LOC_ID, 'SKU-9', 8));

    expect($stock->saves)->toBe(1)
        ->and($stock->movements[0]->delta)->toBe(8)
        ->and($stock->movements[0]->reason)->toBe('cycle count')
        ->and($counts->saved[0]->systemQuantity())->toBe(0)
        ->and($counts->saved[0]->delta())->toBe(8)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.product_located');
});

it('rechaza una cantidad contada negativa', function (): void {
    expect(fn () => cycleHandler(cycleStockRepo(null), cycleCountRepo(), warehouseHandlerOutbox())
        ->handle(new RecordCycleCount(WAREHOUSE_LOC_ID, 'SKU-1', -1)))
        ->toThrow(WarehouseException::class);
});

it('el agregado CycleCount deriva el delta y valida las cantidades', function (): void {
    $count = CycleCount::record(
        CycleCountId::generate(),
        CYCLE_NODE,
        WarehouseLocationId::fromString(WAREHOUSE_LOC_ID),
        'SKU-1',
        10,
        13,
        null,
        new DateTimeImmutable('2026-12-02T10:00:00+00:00'),
    );
    $events = $count->releaseEvents();

    expect($count->delta())->toBe(3)
        ->and($count->countedBy())->toBeNull()
        ->and($events)->toHaveCount(1)
        ->and($events[0]->eventName())->toBe('warehouse.cycle_count_recorded');

    expect(fn () => CycleCount::record(
        CycleCountId::generate(),
        CYCLE_NODE,
        WarehouseLocationId::fromString(WAREHOUSE_LOC_ID),
        'SKU-1',
        -1,
        5,
        null,
        new DateTimeImmutable,
    ))->toThrow(WarehouseException::class);
});
