<?php

declare(strict_types=1);

use Logistics\Capacity\Application\Command\ConsumeCapacity\ConsumeCapacityCommand;
use Logistics\Capacity\Application\Command\ConsumeCapacity\ConsumeCapacityHandler;
use Logistics\Capacity\Application\Command\ReleaseCapacity\ReleaseCapacityCommand;
use Logistics\Capacity\Application\Command\ReleaseCapacity\ReleaseCapacityHandler;
use Logistics\Capacity\Domain\ActiveHorizon;
use Logistics\Capacity\Domain\CapacityBucket;
use Logistics\Capacity\Domain\Contract\ActiveHorizonRepository;
use Logistics\Capacity\Domain\Contract\CapacityRepository;
use Logistics\Capacity\Domain\Contract\DispatchBlackoutRepository;
use Logistics\Capacity\Domain\Contract\DispatchBlackoutSlotRepository;
use Logistics\Capacity\Domain\DispatchBlackoutDay;
use Logistics\Capacity\Domain\DispatchBlackoutSlot;
use Logistics\Capacity\Domain\Exception\CapacityException;
use Logistics\Capacity\Domain\Service\DispatchDayAvailability;
use Logistics\Capacity\Domain\Service\DispatchSlotAvailability;
use Logistics\Capacity\Domain\ValueObject\ActiveHorizonId;
use Logistics\Capacity\Domain\ValueObject\BucketScope;
use Logistics\Capacity\Domain\ValueObject\CapacityBucketId;
use Logistics\Capacity\Domain\ValueObject\CapacityUnit;
use Logistics\Capacity\Domain\ValueObject\DispatchBlackoutDayId;
use Logistics\Capacity\Domain\ValueObject\DispatchBlackoutSlotId;
use Logistics\Capacity\Domain\ValueObject\Quantity;
use Logistics\Capacity\Domain\ValueObject\SlotDate;
use Logistics\Capacity\Domain\ValueObject\TimeSlot;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Clock\Clock;

const BUCKET_NODE = '11111111-1111-7111-8111-111111111111';

/**
 * Repositorio de bloqueos en memoria: devuelve bloqueadas las fechas que se le pasen (string 'Y-m-d').
 *
 * @param list<string> $blockedDates
 */
function inMemoryBlackouts(array $blockedDates = []): DispatchBlackoutRepository
{
    return new class($blockedDates) implements DispatchBlackoutRepository
    {
        /** @param list<string> $blockedDates */
        public function __construct(private array $blockedDates) {}

        public function nextIdentity(): DispatchBlackoutDayId
        {
            return DispatchBlackoutDayId::generate();
        }

        public function save(DispatchBlackoutDay $day): void {}

        public function remove(DispatchBlackoutDay $day): void {}

        public function findByDate(SlotDate $date, ?string $municipalityId): ?DispatchBlackoutDay
        {
            return in_array($date->toString(), $this->blockedDates, true)
                ? DispatchBlackoutDay::block(DispatchBlackoutDayId::generate(), $date, $municipalityId, 'test')
                : null;
        }

        public function isBlocked(SlotDate $date, ?string $municipalityId): bool
        {
            return in_array($date->toString(), $this->blockedDates, true);
        }

        public function listInRange(SlotDate $from, SlotDate $to, ?string $municipalityId = null): array
        {
            return [];
        }
    };
}

/**
 * Repositorio de franjas bloqueadas en memoria: bloquea globalmente las franjas 'HH:MM-HH:MM' que se le
 * pasen.
 *
 * @param list<string> $blockedSlots
 */
function inMemorySlotBlackouts(array $blockedSlots = []): DispatchBlackoutSlotRepository
{
    return new class($blockedSlots) implements DispatchBlackoutSlotRepository
    {
        /** @param list<string> $blockedSlots */
        public function __construct(private array $blockedSlots) {}

        public function nextIdentity(): DispatchBlackoutSlotId
        {
            return DispatchBlackoutSlotId::generate();
        }

        public function save(DispatchBlackoutSlot $slot): void {}

        public function remove(DispatchBlackoutSlot $slot): void {}

        public function findByKey(SlotDate $date, TimeSlot $slot, ?string $municipalityId): ?DispatchBlackoutSlot
        {
            return in_array($slot->toString(), $this->blockedSlots, true)
                ? DispatchBlackoutSlot::block(DispatchBlackoutSlotId::generate(), $date, $slot, $municipalityId, 'test')
                : null;
        }

        public function isBlocked(SlotDate $date, TimeSlot $slot, ?string $municipalityId): bool
        {
            return in_array($slot->toString(), $this->blockedSlots, true);
        }

        public function listForDate(SlotDate $date, ?string $municipalityId): array
        {
            return [];
        }
    };
}

/**
 * Horizonte activo en memoria: null = sin horizonte (no restringe); un string 'Y-m-d' = horizonte hasta
 * esa fecha para cualquier alcance.
 */
function inMemoryHorizon(?string $activeUntil = null): ActiveHorizonRepository
{
    return new class($activeUntil) implements ActiveHorizonRepository
    {
        public function __construct(private ?string $activeUntil) {}

        public function nextIdentity(): ActiveHorizonId
        {
            return ActiveHorizonId::generate();
        }

        public function save(ActiveHorizon $horizon): void {}

        public function findFor(?string $municipalityId): ?ActiveHorizon
        {
            return $this->activeUntil === null
                ? null
                : ActiveHorizon::fromState(ActiveHorizonId::generate(), $municipalityId, SlotDate::fromString($this->activeUntil));
        }

        public function findForZone(string $zoneId): ?ActiveHorizon
        {
            return $this->activeUntil === null
                ? null
                : ActiveHorizon::fromState(ActiveHorizonId::generate(), null, SlotDate::fromString($this->activeUntil), $zoneId);
        }
    };
}

/**
 * Construye el handler de consumo con dependencias permisivas por defecto (sin bloqueos, sin horizonte).
 */
function makeConsumeHandler(
    CapacityRepository $repo,
    OutboxStore $outbox,
    ?DispatchBlackoutRepository $blackouts = null,
    ?ActiveHorizonRepository $horizons = null,
    ?DispatchBlackoutSlotRepository $slotBlackouts = null,
): ConsumeCapacityHandler {
    $blackouts ??= inMemoryBlackouts();
    $horizons ??= inMemoryHorizon();
    $slotBlackouts ??= inMemorySlotBlackouts();

    return new ConsumeCapacityHandler(
        $repo,
        new RecordDomainEvents($outbox, capacityFixedClock()),
        new DispatchDayAvailability($blackouts),
        $horizons,
        new DispatchSlotAvailability($blackouts, $slotBlackouts),
    );
}

/**
 * Repositorio de cupos en memoria para probar el handler sin base de datos. Registra si se pidió el
 * bucket con lock pesimista (findBucketForUpdate) o sin él, para verificar que el consumo siempre
 * serializa la franja.
 */
function inMemoryBuckets(CapacityBucket $bucket): CapacityRepository
{
    return new class($bucket) implements CapacityRepository
    {
        public bool $lockedRead = false;

        public bool $unlockedRead = false;

        public int $saves = 0;

        public function __construct(private CapacityBucket $bucket) {}

        public function nextIdentity(): CapacityBucketId
        {
            return CapacityBucketId::generate();
        }

        public function save(CapacityBucket $bucket): void
        {
            $this->bucket = $bucket;
            $this->saves++;
        }

        public function findById(CapacityBucketId $id): ?CapacityBucket
        {
            return $this->bucket;
        }

        public function findBucket(BucketScope $scope, SlotDate $date, TimeSlot $slot, CapacityUnit $unit): ?CapacityBucket
        {
            $this->unlockedRead = true;

            return $this->bucket;
        }

        public function findBucketForUpdate(BucketScope $scope, SlotDate $date, TimeSlot $slot, CapacityUnit $unit): ?CapacityBucket
        {
            $this->lockedRead = true;

            return $this->bucket;
        }

        public function byDate(SlotDate $date): array
        {
            return [$this->bucket];
        }

        public function inboundByWarehouseAndDate(string $warehouseId, SlotDate $date): array
        {
            return [];
        }
    };
}

/**
 * Colector de mensajes del outbox en memoria.
 */
function collectingOutbox(): OutboxStore
{
    return new class implements OutboxStore
    {
        /** @var list<OutboxMessage> */
        public array $messages = [];

        public function append(OutboxMessage $message): void
        {
            $this->messages[] = $message;
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };
}

/**
 * Reloj fijo para el outbox.
 */
function capacityFixedClock(): Clock
{
    return new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-10-13T12:00:00+00:00');
        }
    };
}

/**
 * Cupo de 10 entregas para el nodo de prueba, en la franja de la mañana.
 */
function tenDeliveryBucket(): CapacityBucket
{
    return CapacityBucket::define(
        CapacityBucketId::generate(),
        BucketScope::forNode(BUCKET_NODE),
        SlotDate::fromString('2026-10-13'),
        TimeSlot::fromString('09:00-13:00'),
        CapacityUnit::Deliveries,
        Quantity::of(10.0),
    );
}

function consumeCommand(float $amount): ConsumeCapacityCommand
{
    return new ConsumeCapacityCommand(BUCKET_NODE, null, '2026-10-13', '09:00-13:00', 'deliveries', $amount);
}

it('consumes capacity atomically under a pessimistic lock and records the event', function (): void {
    $bucket = tenDeliveryBucket();
    $bucket->releaseEvents();
    $repo = inMemoryBuckets($bucket);
    $outbox = collectingOutbox();
    $handler = makeConsumeHandler($repo, $outbox);

    $handler->handle(consumeCommand(4.0));

    expect($bucket->used()->value())->toBe(4.0)
        ->and($bucket->available()->value())->toBe(6.0)
        // Siempre lee con lock (serializa la reserva concurrente), nunca sin él.
        ->and($repo->lockedRead)->toBeTrue()
        ->and($repo->unlockedRead)->toBeFalse()
        ->and($repo->saves)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('capacity.capacity_consumed');
});

it('never over-reserves: a consumption beyond the available amount throws and leaves the bucket unchanged', function (): void {
    $bucket = tenDeliveryBucket();
    $repo = inMemoryBuckets($bucket);
    $handler = makeConsumeHandler($repo, collectingOutbox());

    $handler->handle(consumeCommand(7.0));

    expect(fn () => $handler->handle(consumeCommand(4.0)))
        ->toThrow(CapacityException::class, 'excede');

    // El consumo que excede no se aplica: el disponible no se corrompe.
    expect($bucket->used()->value())->toBe(7.0)
        ->and($bucket->available()->value())->toBe(3.0);
});

it('releases capacity back under the lock', function (): void {
    $bucket = tenDeliveryBucket();
    $repo = inMemoryBuckets($bucket);
    $outbox = collectingOutbox();

    makeConsumeHandler($repo, $outbox)->handle(consumeCommand(8.0));
    (new ReleaseCapacityHandler($repo, new RecordDomainEvents($outbox, capacityFixedClock())))->handle(
        new ReleaseCapacityCommand(BUCKET_NODE, null, '2026-10-13', '09:00-13:00', 'deliveries', 3.0),
    );

    expect($bucket->used()->value())->toBe(5.0)
        ->and($bucket->available()->value())->toBe(5.0)
        ->and($repo->lockedRead)->toBeTrue();
});

it('fails when no bucket exists for the natural key', function (): void {
    $repo = new class implements CapacityRepository
    {
        public function nextIdentity(): CapacityBucketId
        {
            return CapacityBucketId::generate();
        }

        public function save(CapacityBucket $bucket): void {}

        public function findById(CapacityBucketId $id): ?CapacityBucket
        {
            return null;
        }

        public function findBucket(BucketScope $scope, SlotDate $date, TimeSlot $slot, CapacityUnit $unit): ?CapacityBucket
        {
            return null;
        }

        public function findBucketForUpdate(BucketScope $scope, SlotDate $date, TimeSlot $slot, CapacityUnit $unit): ?CapacityBucket
        {
            return null;
        }

        public function byDate(SlotDate $date): array
        {
            return [];
        }

        public function inboundByWarehouseAndDate(string $warehouseId, SlotDate $date): array
        {
            return [];
        }
    };
    $handler = makeConsumeHandler($repo, collectingOutbox());

    expect(fn () => $handler->handle(consumeCommand(1.0)))
        ->toThrow(CapacityException::class, 'no existe un cupo');
});

it('rejects consuming on a blacked-out day (holiday or other reason)', function (): void {
    $bucket = tenDeliveryBucket();
    $repo = inMemoryBuckets($bucket);
    // El 2026-10-13 (la fecha del cupo) está bloqueado.
    $handler = makeConsumeHandler($repo, collectingOutbox(), inMemoryBlackouts(['2026-10-13']));

    expect(fn () => $handler->handle(consumeCommand(1.0)))
        ->toThrow(CapacityException::class, 'bloqueado');

    // No se tocó el cupo: ni lectura con lock ni save.
    expect($repo->lockedRead)->toBeFalse()
        ->and($repo->saves)->toBe(0);
});

it('rejects consuming on a blocked time slot (slot blackout, day still open)', function (): void {
    $bucket = tenDeliveryBucket();
    $repo = inMemoryBuckets($bucket);
    // La franja 09:00-13:00 (la del cupo) está bloqueada, aunque el día no lo esté.
    $handler = makeConsumeHandler($repo, collectingOutbox(), null, null, inMemorySlotBlackouts(['09:00-13:00']));

    expect(fn () => $handler->handle(consumeCommand(1.0)))
        ->toThrow(CapacityException::class, 'franja');

    // No se tocó el cupo: ni lectura con lock ni save.
    expect($repo->lockedRead)->toBeFalse()
        ->and($repo->saves)->toBe(0);
});

it('rejects consuming beyond the active horizon when one is registered', function (): void {
    $bucket = tenDeliveryBucket();
    $repo = inMemoryBuckets($bucket);
    // Horizonte activo solo hasta el 2026-10-12; el cupo es del 2026-10-13 (fuera de horizonte).
    $handler = makeConsumeHandler($repo, collectingOutbox(), null, inMemoryHorizon('2026-10-12'));

    expect(fn () => $handler->handle(consumeCommand(1.0)))
        ->toThrow(CapacityException::class, 'fuera del horizonte');

    expect($repo->lockedRead)->toBeFalse()
        ->and($repo->saves)->toBe(0);
});

it('allows consuming within the active horizon', function (): void {
    $bucket = tenDeliveryBucket();
    $bucket->releaseEvents();
    $repo = inMemoryBuckets($bucket);
    // Horizonte hasta el 2026-10-31: el cupo del 2026-10-13 cae dentro.
    $handler = makeConsumeHandler($repo, collectingOutbox(), null, inMemoryHorizon('2026-10-31'));

    $handler->handle(consumeCommand(2.0));

    expect($bucket->used()->value())->toBe(2.0)
        ->and($repo->saves)->toBe(1);
});
