<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStockHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

const PUTAWAYTEST_BARCODE = '7501234567890';

// warehouseHandlerClock() y warehouseHandlerOutbox() viven en CreateLocationHandlerTest (mismo proceso Pest).

const PUT_AWAY_LOC = '0190a0b0-0000-7000-8000-0000000000e1';
const PUT_AWAY_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

/**
 * Repo de inventario que CAPTURA los movimientos del ledger, para aseverar delta y motivo.
 *
 * @return LocationStockRepository&object{saves: int, movements: list<StockMovement>}
 */
function putAwayStockRepo(?LocationStock $existing = null): LocationStockRepository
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
 * Lado de lectura falso: resuelve (o no) el código de barras al SKU dado.
 */
function putAwayBarcodeStore(?string $sku): WarehouseQueryStore
{
    return new class($sku) implements WarehouseQueryStore
    {
        public function __construct(private ?string $sku) {}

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
            return $this->sku;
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
            return ['layout' => null, 'bins' => []];
        }
    };
}

function putAwayExistingStock(int $quantity = 10): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString(PUT_AWAY_LOC),
        PUT_AWAY_NODE,
        'SKU-1',
        $quantity,
    );
    $stock->releaseEvents();

    return $stock;
}

it('ubica por primera vez cuando el SKU no estaba en la ubicación (locate)', function (): void {
    $stockRepo = putAwayStockRepo(null);
    $outbox = warehouseHandlerOutbox();
    $handler = new PutAwayScannedStockHandler(
        $stockRepo,
        putAwayBarcodeStore('SKU-1'),
        warehouseCapacityChecker(),
        new RecordDomainEvents($outbox, warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    $handler->handle(new PutAwayScannedStock(PUTAWAYTEST_BARCODE, PUT_AWAY_NODE, PUT_AWAY_LOC, 5));

    expect($stockRepo->saves)->toBe(1)
        ->and($stockRepo->movements)->toHaveCount(1)
        ->and($stockRepo->movements[0]->delta)->toBe(5)
        ->and($stockRepo->movements[0]->reason)->toBe('put_away')
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.product_located');
});

it('ajusta en positivo cuando el SKU ya estaba ubicado (adjust)', function (): void {
    $stockRepo = putAwayStockRepo(putAwayExistingStock(10));
    $outbox = warehouseHandlerOutbox();
    $handler = new PutAwayScannedStockHandler(
        $stockRepo,
        putAwayBarcodeStore('SKU-1'),
        warehouseCapacityChecker(),
        new RecordDomainEvents($outbox, warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    $handler->handle(new PutAwayScannedStock(PUTAWAYTEST_BARCODE, PUT_AWAY_NODE, PUT_AWAY_LOC, 5));

    expect($stockRepo->saves)->toBe(1)
        ->and($stockRepo->movements)->toHaveCount(1)
        ->and($stockRepo->movements[0]->delta)->toBe(5)
        ->and($stockRepo->movements[0]->reason)->toBe('put_away')
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_inventory_adjusted');
});

it('respeta un motivo explícito en el ledger', function (): void {
    $stockRepo = putAwayStockRepo(null);
    $handler = new PutAwayScannedStockHandler(
        $stockRepo,
        putAwayBarcodeStore('SKU-1'),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    $handler->handle(new PutAwayScannedStock(PUTAWAYTEST_BARCODE, PUT_AWAY_NODE, PUT_AWAY_LOC, 3, 'receiving GR-42'));

    expect($stockRepo->movements[0]->reason)->toBe('receiving GR-42');
});

it('rechaza un código de barras desconocido', function (): void {
    $handler = new PutAwayScannedStockHandler(
        putAwayStockRepo(null),
        putAwayBarcodeStore(null),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new PutAwayScannedStock('0000', PUT_AWAY_NODE, PUT_AWAY_LOC, 5)))
        ->toThrow(WarehouseException::class);
});

it('rechaza una cantidad no positiva', function (): void {
    $handler = new PutAwayScannedStockHandler(
        putAwayStockRepo(null),
        putAwayBarcodeStore('SKU-1'),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new PutAwayScannedStock(PUTAWAYTEST_BARCODE, PUT_AWAY_NODE, PUT_AWAY_LOC, 0)))
        ->toThrow(WarehouseException::class);
});
