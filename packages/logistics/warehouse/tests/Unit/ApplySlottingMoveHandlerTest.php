<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMove;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMoveHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseCapacityChecker(), warehouseHandlerClock() y warehouseHandlerOutbox() viven en
// CreateLocationHandlerTest (mismo proceso Pest).

const RESLOT_NODE = '0190a0b0-0000-7000-8000-0000000000aa';
const RESLOT_ORIGIN = '0190a0b0-0000-7000-8000-0000000000f1';
const RESLOT_DEST = '0190a0b0-0000-7000-8000-0000000000f2';
const RESLOT_SKU = 'SKU-RESLOT';

/**
 * Repo de inventario que resuelve el stock por ubicación y CAPTURA saves y asientos del ledger, para aseverar
 * deltas, motivo y ref de correlación del re-slotting.
 *
 * @param  array<string, LocationStock>                                               $byLocation stock vigente indexado por id de ubicación
 * @return LocationStockRepository&object{saves: int, movements: list<StockMovement>}
 */
function reslotStockRepo(array $byLocation): LocationStockRepository
{
    return new class($byLocation) implements LocationStockRepository
    {
        public int $saves = 0;

        /** @var list<StockMovement> */
        public array $movements = [];

        /** @param array<string, LocationStock> $byLocation */
        public function __construct(private array $byLocation) {}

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
            return $this->byLocation[$locationId->toString()] ?? null;
        }

        public function findByLocationSkuLotSerial(WarehouseLocationId $locationId, string $sku, ?string $lot, ?string $serial): ?LocationStock
        {
            return $this->byLocation[$locationId->toString()] ?? null;
        }

        public function appendMovement(StockMovement $movement): void
        {
            $this->movements[] = $movement;
        }
    };
}

/**
 * Stock ya ubicado en una ubicación, con sus eventos iniciales de alta ya consumidos (como en persistencia).
 */
function reslotStock(string $locationId, int $quantity): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString($locationId),
        RESLOT_NODE,
        RESLOT_SKU,
        $quantity,
    );
    $stock->releaseEvents();

    return $stock;
}

function reslotHandler(LocationStockRepository $repo, object $outbox): ApplySlottingMoveHandler
{
    return new ApplySlottingMoveHandler(
        $repo,
        warehouseCapacityChecker(),
        new RecordDomainEvents($outbox, warehouseHandlerClock()),
        warehouseHandlerClock(),
    );
}

it('resta en el origen y suma en un destino ya existente', function (): void {
    $repo = reslotStockRepo([
        RESLOT_ORIGIN => reslotStock(RESLOT_ORIGIN, 10),
        RESLOT_DEST => reslotStock(RESLOT_DEST, 2),
    ]);
    $outbox = warehouseHandlerOutbox();

    reslotHandler($repo, $outbox)->handle(new ApplySlottingMove(
        nodeId: RESLOT_NODE,
        sku: RESLOT_SKU,
        originLocationId: RESLOT_ORIGIN,
        destinationLocationId: RESLOT_DEST,
        quantity: 5,
    ));

    expect($repo->saves)->toBe(2)
        ->and($repo->movements)->toHaveCount(2)
        ->and($repo->movements[0]->delta)->toBe(-5)
        ->and($repo->movements[0]->reason)->toBe('reslotting')
        ->and($repo->movements[1]->delta)->toBe(5)
        ->and($repo->movements[1]->reason)->toBe('reslotting')
        // Ambos asientos correlacionan por la misma ref (reslot como un solo hecho auditable).
        ->and($repo->movements[0]->ref)->not->toBeNull()
        ->and($repo->movements[1]->ref)->toBe($repo->movements[0]->ref)
        ->and($outbox->messages)->toHaveCount(2)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_inventory_adjusted')
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.location_inventory_adjusted');
});

it('ubica el destino cuando todavía no tenía el SKU (locate)', function (): void {
    $repo = reslotStockRepo([
        RESLOT_ORIGIN => reslotStock(RESLOT_ORIGIN, 8),
    ]);
    $outbox = warehouseHandlerOutbox();

    reslotHandler($repo, $outbox)->handle(new ApplySlottingMove(
        nodeId: RESLOT_NODE,
        sku: RESLOT_SKU,
        originLocationId: RESLOT_ORIGIN,
        destinationLocationId: RESLOT_DEST,
        quantity: 3,
    ));

    expect($repo->saves)->toBe(2)
        ->and($repo->movements)->toHaveCount(2)
        ->and($repo->movements[1]->delta)->toBe(3)
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.product_located');
});

it('rechaza mover a la misma ubicación', function (): void {
    $repo = reslotStockRepo([RESLOT_ORIGIN => reslotStock(RESLOT_ORIGIN, 10)]);

    expect(fn () => reslotHandler($repo, warehouseHandlerOutbox())->handle(new ApplySlottingMove(
        nodeId: RESLOT_NODE,
        sku: RESLOT_SKU,
        originLocationId: RESLOT_ORIGIN,
        destinationLocationId: RESLOT_ORIGIN,
        quantity: 1,
    )))->toThrow(WarehouseException::class);
});

it('rechaza una cantidad no positiva', function (): void {
    $repo = reslotStockRepo([RESLOT_ORIGIN => reslotStock(RESLOT_ORIGIN, 10)]);

    expect(fn () => reslotHandler($repo, warehouseHandlerOutbox())->handle(new ApplySlottingMove(
        nodeId: RESLOT_NODE,
        sku: RESLOT_SKU,
        originLocationId: RESLOT_ORIGIN,
        destinationLocationId: RESLOT_DEST,
        quantity: 0,
    )))->toThrow(WarehouseException::class);
});

it('rechaza cuando el origen no tiene el SKU ubicado', function (): void {
    $repo = reslotStockRepo([]);

    expect(fn () => reslotHandler($repo, warehouseHandlerOutbox())->handle(new ApplySlottingMove(
        nodeId: RESLOT_NODE,
        sku: RESLOT_SKU,
        originLocationId: RESLOT_ORIGIN,
        destinationLocationId: RESLOT_DEST,
        quantity: 5,
    )))->toThrow(WarehouseException::class);
});

it('rechaza mover más de lo que hay en el origen (no deja saldo negativo)', function (): void {
    $repo = reslotStockRepo([
        RESLOT_ORIGIN => reslotStock(RESLOT_ORIGIN, 3),
        RESLOT_DEST => reslotStock(RESLOT_DEST, 0),
    ]);

    expect(fn () => reslotHandler($repo, warehouseHandlerOutbox())->handle(new ApplySlottingMove(
        nodeId: RESLOT_NODE,
        sku: RESLOT_SKU,
        originLocationId: RESLOT_ORIGIN,
        destinationLocationId: RESLOT_DEST,
        quantity: 5,
    )))->toThrow(WarehouseException::class);
});
