<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Event\ShipmentDelivered;
use Logistics\Execution\Domain\Event\ShipmentPartiallyDelivered;
use Logistics\Execution\Domain\Model\Delivery;
use Logistics\Execution\Domain\ValueObject\CollectedPayment;
use Logistics\Execution\Domain\ValueObject\DeliveryId;
use Logistics\Execution\Domain\ValueObject\DeliveryStatus;
use Logistics\Execution\Domain\ValueObject\DeviceContext;
use Logistics\Execution\Domain\ValueObject\GeoPoint;
use Logistics\Execution\Domain\ValueObject\PaymentMethod;
use Logistics\Execution\Domain\ValueObject\ProofOfDelivery;

const PARTIAL_TEST_AT = '2026-12-01T12:00:00Z';

function partialDelivery(): Delivery
{
    $d = Delivery::start(DeliveryId::generate(), 'SHIP-PARTIAL', 'VEH-1');
    $geo = GeoPoint::of(-16.5, -68.1);
    $dev = DeviceContext::of('dev', 'usr');
    foreach (['U-1', 'U-2', 'U-3'] as $u) {
        $d->recordPreparationScan($u, $geo, $dev, new DateTimeImmutable('2026-12-01T08:00:00Z'), "prep-{$u}");
    }
    foreach (['U-1', 'U-2', 'U-3'] as $u) {
        $d->recordLoadScan($u, $geo, $dev, new DateTimeImmutable('2026-12-01T09:00:00Z'), "load-{$u}");
    }
    $d->releaseEvents();

    return $d;
}

function partialProof(string $confirmation = 'QR-PART'): ProofOfDelivery
{
    return ProofOfDelivery::of($confirmation, null, new DateTimeImmutable(PARTIAL_TEST_AT));
}

function partialGeo(): GeoPoint
{
    return GeoPoint::of(-16.5, -68.1);
}

function partialDevice(): DeviceContext
{
    return DeviceContext::of('dev', 'usr');
}

// --- Entrega parcial: primer lote ---

it('delivers a partial batch and stays PartiallyDelivered', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );

    expect($d->status())->toBe(DeliveryStatus::PartiallyDelivered)
        ->and($d->deliveredUnitIds())->toBe(['U-1']);

    $events = $d->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ShipmentPartiallyDelivered::class);

    /** @var ShipmentPartiallyDelivered $partial */
    $partial = $events[0];
    expect($partial->deliveredUnitIds)->toBe(['U-1'])
        ->and($partial->allDeliveredIds)->toBe(['U-1'])
        ->and($partial->totalUnits)->toBe(3)
        ->and($partial->eventName())->toBe('execution.shipment_partially_delivered');
});

// --- Segundo lote: acumula y completa ---

it('accumulates units across batches and completes on the last one', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof('QR-1'),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );
    $d->releaseEvents();

    $d->recordProofOfDeliveryForUnits(
        ['U-2', 'U-3'],
        partialProof('QR-2'),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable('2026-12-01T12:30:00Z'),
        'k-batch-2',
        3,
    );

    expect($d->status())->toBe(DeliveryStatus::Delivered)
        ->and($d->deliveredUnitIds())->toBe(['U-1', 'U-2', 'U-3']);

    $events = $d->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ShipmentDelivered::class);
});

// --- Legado: totalUnitsInShipment=0 cierra siempre ---

it('closes immediately when totalUnitsInShipment is 0 (legacy)', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-legacy',
        0,
    );

    expect($d->status())->toBe(DeliveryStatus::Delivered);
    $events = $d->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ShipmentDelivered::class);
});

// --- Fallo desde PartiallyDelivered ---

it('allows failure from PartiallyDelivered (remaining units failed)', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );
    $d->releaseEvents();
    expect($d->status())->toBe(DeliveryStatus::PartiallyDelivered);

    $d->recordFailed(
        'CUSTOMER_ABSENT',
        null,
        'U-2',
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable('2026-12-01T13:00:00Z'),
        'k-fail',
    );

    expect($d->status())->toBe(DeliveryStatus::Failed);
});

// --- Reasignación de vehículo desde PartiallyDelivered ---

it('allows vehicle reassignment from PartiallyDelivered', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );
    $d->releaseEvents();

    $d->reassignVehicle('VEH-NEW', new DateTimeImmutable(PARTIAL_TEST_AT));

    expect($d->vehicleId())->toBe('VEH-NEW');
});

// --- Idempotencia: re-enviar el mismo lote es no-op ---

it('is idempotent: replaying the same batch key is a no-op', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );
    $d->releaseEvents();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );

    expect($d->status())->toBe(DeliveryStatus::PartiallyDelivered)
        ->and($d->deliveredUnitIds())->toBe(['U-1'])
        ->and($d->releaseEvents())->toBe([]);
});

// --- Restauración del estado ---

it('restores deliveredUnitIds on reconstitution', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1', 'U-2'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-batch-1',
        3,
    );

    $reloaded = Delivery::reconstitute(
        $d->id(),
        $d->shipmentId(),
        $d->vehicleId(),
        $d->status(),
        $d->scans(),
        $d->proofOfDelivery(),
        $d->failureReason(),
    );
    $reloaded->restoreDeliveredUnits(['U-1', 'U-2']);

    expect($reloaded->deliveredUnitIds())->toBe(['U-1', 'U-2'])
        ->and($reloaded->status())->toBe(DeliveryStatus::PartiallyDelivered);

    $reloaded->recordProofOfDeliveryForUnits(
        ['U-3'],
        partialProof('QR-FINAL'),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable('2026-12-01T13:00:00Z'),
        'k-batch-2',
        3,
    );

    expect($reloaded->status())->toBe(DeliveryStatus::Delivered)
        ->and($reloaded->deliveredUnitIds())->toBe(['U-1', 'U-2', 'U-3']);
});

// --- COD parcial: cada lote de POD puede traer su propio cobro ---

it('emits a PaymentCollected per batch that carries a COD payment', function (): void {
    $d = partialDelivery();

    // Primer lote con cobro (sigue PartiallyDelivered).
    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-cod-1',
        3,
        CollectedPayment::of(PaymentMethod::Cash, 5000),
    );

    $firstNames = array_map(static fn ($e): string => $e->eventName(), $d->releaseEvents());
    expect($d->status())->toBe(DeliveryStatus::PartiallyDelivered)
        ->and($firstNames)->toContain('execution.shipment_partially_delivered')
        ->and($firstNames)->toContain('execution.payment_collected')
        ->and($d->collectedPayment()?->amountCents)->toBe(5000);

    // Segundo lote con otro cobro (cierra la entrega) → su propio PaymentCollected.
    $d->recordProofOfDeliveryForUnits(
        ['U-2', 'U-3'],
        partialProof('QR-2'),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable('2026-12-01T12:30:00Z'),
        'k-cod-2',
        3,
        CollectedPayment::of(PaymentMethod::Qr, 7000),
    );

    $secondNames = array_map(static fn ($e): string => $e->eventName(), $d->releaseEvents());
    expect($d->status())->toBe(DeliveryStatus::Delivered)
        ->and($secondNames)->toContain('execution.shipment_delivered')
        ->and($secondNames)->toContain('execution.payment_collected')
        // La foto del cobro guarda el último registrado.
        ->and($d->collectedPayment()?->amountCents)->toBe(7000)
        ->and($d->collectedPayment()?->method)->toBe(PaymentMethod::Qr);
});

it('a partial batch without payment emits no PaymentCollected', function (): void {
    $d = partialDelivery();

    $d->recordProofOfDeliveryForUnits(
        ['U-1'],
        partialProof(),
        partialGeo(),
        partialDevice(),
        new DateTimeImmutable(PARTIAL_TEST_AT),
        'k-nocod',
        3,
    );

    $names = array_map(static fn ($e): string => $e->eventName(), $d->releaseEvents());
    expect($names)->not->toContain('execution.payment_collected')
        ->and($d->collectedPayment())->toBeNull();
});
