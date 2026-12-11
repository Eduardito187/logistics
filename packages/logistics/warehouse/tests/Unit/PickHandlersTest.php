<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPickHandler;
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservations;
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservationsHandler;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservation;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservationHandler;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePick;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePickHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\PickReservation;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationStatus;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseHandlerOutbox() y warehouseHandlerClock() viven en CreateLocationHandlerTest (mismo proceso Pest).

const PICK_LOC_ID = '0190a0b0-0000-7000-8000-0000000000e1';
const PICK_NODE_ID = '0190a0b0-0000-7000-8000-0000000000aa';

function pickStock(int $quantity = 10, int $reserve = 0): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString(PICK_LOC_ID),
        PICK_NODE_ID,
        'SKU-1',
        $quantity,
    );
    if ($reserve > 0) {
        $stock->reserve($reserve);
    }
    $stock->releaseEvents();

    return $stock;
}

/**
 * Repo de inventario que captura saves y movimientos y resuelve el stock dado por cualquiera de sus finders.
 *
 * @return LocationStockRepository&object{saves: int, movements: list<StockMovement>}
 */
function pickStockRepo(?LocationStock $stock): LocationStockRepository
{
    return new class($stock) implements LocationStockRepository
    {
        public int $saves = 0;

        /** @var list<StockMovement> */
        public array $movements = [];

        public function __construct(private ?LocationStock $stock) {}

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
            return $this->stock;
        }

        public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock
        {
            return $this->stock;
        }

        public function findByLocationSkuLotSerial(WarehouseLocationId $locationId, string $sku, ?string $lot, ?string $serial): ?LocationStock
        {
            return $this->stock;
        }

        public function appendMovement(StockMovement $movement): void
        {
            $this->movements[] = $movement;
        }
    };
}

/**
 * Repo de reservas en memoria: devuelve una reserva preexistente (idempotencia / confirm / release) y/o un
 * lote vencido (barrido), y captura lo guardado.
 *
 * @param  list<PickReservation>                                          $due
 * @return PickReservationRepository&object{saved: list<PickReservation>}
 */
function pickReservationRepo(?PickReservation $existing = null, array $due = []): PickReservationRepository
{
    return new class($existing, $due) implements PickReservationRepository
    {
        /** @var list<PickReservation> */
        public array $saved = [];

        /**
         * @param list<PickReservation> $due
         */
        public function __construct(private ?PickReservation $existing, private array $due) {}

        public function nextIdentity(): PickReservationId
        {
            return PickReservationId::generate();
        }

        public function save(PickReservation $reservation): void
        {
            $this->saved[] = $reservation;
        }

        public function findByPickRef(string $pickRef): ?PickReservation
        {
            return $this->existing;
        }

        public function dueForExpiry(DateTimeImmutable $now, int $limit = 200): array
        {
            return $this->due;
        }
    };
}

function pickActiveReservation(LocationStock $stock, int $qty = 4, string $pickRef = 'PICK-1'): PickReservation
{
    $reservation = PickReservation::open(
        PickReservationId::generate(),
        $stock->nodeId(),
        $stock->locationId(),
        $stock->id(),
        $stock->sku(),
        null,
        null,
        $qty,
        $pickRef,
        'ORD-9',
        new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
        'device-1',
        'device',
        new DateTimeImmutable('2026-12-01T09:00:00+00:00'),
    );
    $reservation->releaseEvents();

    return $reservation;
}

// --- Modo LEGADO (sin pick_ref): sólo el contador agregado -------------------------------------------------

it('ReservePick (legado) reserva, guarda y publica el evento (sin reserva identificable ni movimiento)', function (): void {
    $repo = pickStockRepo(pickStock(10));
    $reservations = pickReservationRepo();
    $outbox = warehouseHandlerOutbox();
    $handler = new ReservePickHandler($repo, $reservations, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ReservePick(PICK_LOC_ID, 'SKU-1', 4));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toHaveCount(0)
        ->and($reservations->saved)->toHaveCount(0)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reserved');
});

it('ConfirmPick (legado) confirma, asienta el movimiento negativo y publica el evento', function (): void {
    $repo = pickStockRepo(pickStock(10, 4));
    $outbox = warehouseHandlerOutbox();
    $handler = new ConfirmPickHandler($repo, pickReservationRepo(), new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ConfirmPick(PICK_LOC_ID, 'SKU-1', 4));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toHaveCount(1)
        ->and($repo->movements[0]->delta)->toBe(-4)
        ->and($repo->movements[0]->reason)->toBe('pick')
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_confirmed');
});

it('ReleasePickReservation (legado) libera, guarda y publica el evento (sin movimiento)', function (): void {
    $repo = pickStockRepo(pickStock(10, 4));
    $outbox = warehouseHandlerOutbox();
    $handler = new ReleasePickReservationHandler($repo, pickReservationRepo(), new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ReleasePickReservation(PICK_LOC_ID, 'SKU-1', 4));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toHaveCount(0)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reservation_released');
});

// --- Modo IDENTIFICABLE (con pick_ref): reserva de primera clase ------------------------------------------

it('ReservePick (identificable) crea la reserva idempotente y publica ambos eventos', function (): void {
    $repo = pickStockRepo(pickStock(10));
    $reservations = pickReservationRepo();
    $outbox = warehouseHandlerOutbox();
    $handler = new ReservePickHandler($repo, $reservations, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ReservePick(PICK_LOC_ID, 'SKU-1', 4, pickRef: 'PICK-1', orderRef: 'ORD-9'));

    expect($repo->saves)->toBe(1)
        ->and($reservations->saved)->toHaveCount(1)
        ->and($reservations->saved[0]->pickRef())->toBe('PICK-1')
        ->and($reservations->saved[0]->quantity())->toBe(4)
        ->and($reservations->saved[0]->expiresAt())->not->toBeNull()
        ->and($outbox->messages)->toHaveCount(2)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reserved')
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.pick_reservation_opened');
});

it('ReservePick (identificable) es idempotente: un pick_ref ya reservado es un no-op', function (): void {
    $repo = pickStockRepo(pickStock(10));
    $reservations = pickReservationRepo(pickActiveReservation(pickStock(10), 4, 'PICK-1'));
    $outbox = warehouseHandlerOutbox();
    $handler = new ReservePickHandler($repo, $reservations, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ReservePick(PICK_LOC_ID, 'SKU-1', 4, pickRef: 'PICK-1'));

    expect($repo->saves)->toBe(0)
        ->and($reservations->saved)->toHaveCount(0)
        ->and($outbox->messages)->toHaveCount(0);
});

it('ConfirmPick (identificable) confirma la reserva concreta y la marca confirmada', function (): void {
    $stock = pickStock(10, 4);
    $repo = pickStockRepo($stock);
    $reservations = pickReservationRepo(pickActiveReservation($stock, 4, 'PICK-1'));
    $outbox = warehouseHandlerOutbox();
    $handler = new ConfirmPickHandler($repo, $reservations, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ConfirmPick(PICK_LOC_ID, 'SKU-1', 4, pickRef: 'PICK-1'));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toHaveCount(1)
        ->and($repo->movements[0]->delta)->toBe(-4)
        ->and($repo->movements[0]->ref)->toBe('PICK-1')
        ->and($reservations->saved)->toHaveCount(1)
        ->and($reservations->saved[0]->status())->toBe(PickReservationStatus::Confirmed)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_confirmed')
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.pick_reservation_resolved');
});

it('ConfirmPick (identificable) es idempotente cuando la reserva ya está confirmada', function (): void {
    $stock = pickStock(10, 4);
    $reservation = pickActiveReservation($stock, 4, 'PICK-1');
    $reservation->confirm(new DateTimeImmutable('2026-12-01T11:00:00+00:00'));
    $reservation->releaseEvents();

    $repo = pickStockRepo($stock);
    $handler = new ConfirmPickHandler($repo, pickReservationRepo($reservation), new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ConfirmPick(PICK_LOC_ID, 'SKU-1', 4, pickRef: 'PICK-1'));

    expect($repo->saves)->toBe(0)
        ->and($repo->movements)->toHaveCount(0);
});

it('ReleasePickReservation (identificable) libera la reserva concreta y repone el disponible', function (): void {
    $stock = pickStock(10, 4);
    $repo = pickStockRepo($stock);
    $reservations = pickReservationRepo(pickActiveReservation($stock, 4, 'PICK-1'));
    $outbox = warehouseHandlerOutbox();
    $handler = new ReleasePickReservationHandler($repo, $reservations, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ReleasePickReservation(PICK_LOC_ID, 'SKU-1', 4, pickRef: 'PICK-1'));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toHaveCount(0)
        ->and($reservations->saved[0]->status())->toBe(PickReservationStatus::Released)
        ->and($stock->available())->toBe(10)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reservation_released')
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.pick_reservation_resolved');
});

it('ConfirmPick (identificable) rechaza una reserva ya liberada', function (): void {
    $stock = pickStock(10, 4);
    $reservation = pickActiveReservation($stock, 4, 'PICK-1');
    $reservation->release(new DateTimeImmutable('2026-12-01T11:00:00+00:00'));
    $reservation->releaseEvents();

    $handler = new ConfirmPickHandler(pickStockRepo($stock), pickReservationRepo($reservation), new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()), warehouseHandlerClock());

    expect(fn () => $handler->handle(new ConfirmPick(PICK_LOC_ID, 'SKU-1', 4, pickRef: 'PICK-1')))
        ->toThrow(WarehouseException::class);
});

// --- Barrido de expiración (W-021) ------------------------------------------------------------------------

it('ReleaseExpiredPickReservations libera el disponible y vence cada reserva del lote', function (): void {
    $stock = pickStock(10, 4);
    $reservation = pickActiveReservation($stock, 4, 'PICK-1');

    $repo = pickStockRepo($stock);
    $reservations = pickReservationRepo(due: [$reservation]);
    $outbox = warehouseHandlerOutbox();
    $handler = new ReleaseExpiredPickReservationsHandler($reservations, $repo, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ReleaseExpiredPickReservations(50));

    expect($repo->saves)->toBe(1)
        ->and($stock->available())->toBe(10)
        ->and($reservations->saved)->toHaveCount(1)
        ->and($reservations->saved[0]->status())->toBe(PickReservationStatus::Expired)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reservation_released')
        ->and($outbox->messages[1]->eventName())->toBe('warehouse.pick_reservation_resolved');
});
