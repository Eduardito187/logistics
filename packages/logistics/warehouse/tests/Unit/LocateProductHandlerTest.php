<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\LocateProduct\LocateProduct;
use Logistics\Warehouse\Application\Command\LocateProduct\LocateProductHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\LocationStatus;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseHandlerClock() y warehouseHandlerOutbox() viven en CreateLocationHandlerTest (mismo proceso Pest).

const WAREHOUSE_LOC_ID = '0190a0b0-0000-7000-8000-0000000000e1';

function warehouseActiveLocation(bool $active = true): WarehouseLocation
{
    $location = WarehouseLocation::reconstitute(
        WarehouseLocationId::fromString(WAREHOUSE_LOC_ID),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'A-01-03-B',
        LocationPath::of('A', '01', '03', 'B'),
        $active ? LocationStatus::Active : LocationStatus::Inactive,
    );
    $location->releaseEvents();

    return $location;
}

function warehouseLocationRepoReturning(?WarehouseLocation $location): WarehouseLocationRepository
{
    return new class($location) implements WarehouseLocationRepository
    {
        public function __construct(private ?WarehouseLocation $location) {}

        public function nextIdentity(): WarehouseLocationId
        {
            return WarehouseLocationId::generate();
        }

        public function save(WarehouseLocation $location): void {}

        public function findById(WarehouseLocationId $id): ?WarehouseLocation
        {
            return $this->location;
        }

        public function codeExists(string $nodeId, string $code): bool
        {
            return false;
        }

        public function idsByCode(string $nodeId, array $codes): array
        {
            return [];
        }

        public function unplacedBinIds(string $nodeId): array
        {
            return [];
        }

        public function saveGeometries(array $placements): void
        {
            // Doble de test: este caso no ejercita el guardado por lotes de geometrías.
        }
    };
}

function warehouseStockRepo(?LocationStock $existing = null): LocationStockRepository
{
    return new class($existing) implements LocationStockRepository
    {
        public int $saves = 0;

        public int $movements = 0;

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
            $this->movements++;
        }
    };
}

it('ubica un producto en una ubicación activa, guarda y registra el movimiento inicial', function (): void {
    $locations = warehouseLocationRepoReturning(warehouseActiveLocation());
    $stock = warehouseStockRepo();
    $outbox = warehouseHandlerOutbox();
    $handler = new LocateProductHandler(
        $locations,
        $stock,
        warehouseCapacityChecker(),
        new RecordDomainEvents($outbox, warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    $handler->handle(new LocateProduct(WAREHOUSE_LOC_ID, 'SKU-1', 12));

    expect($stock->saves)->toBe(1)
        ->and($stock->movements)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.product_located');
});

it('no registra movimiento cuando la cantidad inicial es 0', function (): void {
    $stock = warehouseStockRepo();
    $handler = new LocateProductHandler(
        warehouseLocationRepoReturning(warehouseActiveLocation()),
        $stock,
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    $handler->handle(new LocateProduct(WAREHOUSE_LOC_ID, 'SKU-1', 0));

    expect($stock->saves)->toBe(1)
        ->and($stock->movements)->toBe(0);
});

it('rechaza ubicar en una ubicación inexistente', function (): void {
    $handler = new LocateProductHandler(
        warehouseLocationRepoReturning(null),
        warehouseStockRepo(),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new LocateProduct(WAREHOUSE_LOC_ID, 'SKU-1', 1)))
        ->toThrow(WarehouseException::class);
});

it('rechaza ubicar en una ubicación inactiva', function (): void {
    $handler = new LocateProductHandler(
        warehouseLocationRepoReturning(warehouseActiveLocation(active: false)),
        warehouseStockRepo(),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new LocateProduct(WAREHOUSE_LOC_ID, 'SKU-1', 1)))
        ->toThrow(WarehouseException::class);
});

it('rechaza ubicar un SKU ya ubicado en esa ubicación', function (): void {
    $existing = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString(WAREHOUSE_LOC_ID),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'SKU-1',
        5,
    );
    $handler = new LocateProductHandler(
        warehouseLocationRepoReturning(warehouseActiveLocation()),
        warehouseStockRepo($existing),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new LocateProduct(WAREHOUSE_LOC_ID, 'SKU-1', 1)))
        ->toThrow(WarehouseException::class);
});
