<?php

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Outbox\CloseFinalLegOnCarrierDelivery;

/*
| Reactor `carriers.carrier_shipment_delivered` → cierra el ÚLTIMO tramo tercerizado del envío con la hora
| de entrega del tercero. Idempotente y tolerante. Contra PostgreSQL (base logistics_test), porque escribe
| sobre `shipment_legs` por el query builder real.
*/

beforeEach(function (): void {
    $this->connection = app(ConnectionInterface::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Inserta un tramo del envío con los campos mínimos y devuelve su id. */
function cflLeg(string $shipmentId, int $seq, string $haulageMode, string $status, ?string $carrierId = null): string
{
    $id = Uuid::generate()->value;
    DB::table('shipment_legs')->insert([
        'id' => $id,
        'shipment_id' => $shipmentId,
        'seq' => $seq,
        'haulage_mode' => $haulageMode,
        'carrier_id' => $carrierId,
        'status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/**
 * @param array<string, mixed> $payload
 */
function cflMessage(string $event, array $payload): OutboxMessage
{
    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'test.aggregate',
        Uuid::generate()->value,
        $event,
        $payload,
        OutboxStatus::Pending,
        0,
        new DateTimeImmutable,
        new DateTimeImmutable,
        null,
        null,
    );
}

it('cierra el último tramo tercerizado con la hora de entrega y no toca el tramo propio', function (): void {
    $shipmentId = Uuid::generate()->value;
    $deliveredAt = '2026-12-01T15:30:00+00:00';

    $ownLeg = cflLeg($shipmentId, 1, 'own_fleet', 'closed');
    $carrierLeg = cflLeg($shipmentId, 2, 'third_party', 'in_transit', Uuid::generate()->value);

    (new CloseFinalLegOnCarrierDelivery($this->connection))->dispatch(cflMessage(
        'carriers.carrier_shipment_delivered',
        [
            'shipment_id' => $shipmentId,
            'carrier_id' => Uuid::generate()->value,
            'trip_id' => Uuid::generate()->value,
            'delivered_at' => $deliveredAt,
            'evidence_photo_url' => null,
            'evidence_id' => null,
            'actor_id' => Uuid::generate()->value,
        ],
    ));

    $closed = DB::table('shipment_legs')->where('id', $carrierLeg)->first();
    $own = DB::table('shipment_legs')->where('id', $ownLeg)->first();

    expect($closed?->status)->toBe('closed')
        ->and($closed?->arrived_at)->not->toBeNull()
        ->and($own?->status)->toBe('closed');
});

it('es idempotente: reaplicar no cambia la hora ya grabada', function (): void {
    $shipmentId = Uuid::generate()->value;
    $carrierLeg = cflLeg($shipmentId, 1, 'third_party', 'in_transit', Uuid::generate()->value);

    $reactor = new CloseFinalLegOnCarrierDelivery($this->connection);
    $message = cflMessage('carriers.carrier_shipment_delivered', [
        'shipment_id' => $shipmentId,
        'delivered_at' => '2026-12-01T15:30:00+00:00',
    ]);

    $reactor->dispatch($message);
    $firstArrival = DB::table('shipment_legs')->where('id', $carrierLeg)->value('arrived_at');

    // Reprocesar con OTRA hora no debe reescribir el tramo ya cerrado.
    $reactor->dispatch(cflMessage('carriers.carrier_shipment_delivered', [
        'shipment_id' => $shipmentId,
        'delivered_at' => '2026-12-02T09:00:00+00:00',
    ]));
    $secondArrival = DB::table('shipment_legs')->where('id', $carrierLeg)->value('arrived_at');

    expect($secondArrival)->toBe($firstArrival);
});

it('no hace nada si el envío no tiene tramo tercerizado (tolerante)', function (): void {
    $shipmentId = Uuid::generate()->value;
    $ownLeg = cflLeg($shipmentId, 1, 'own_fleet', 'in_transit');

    (new CloseFinalLegOnCarrierDelivery($this->connection))->dispatch(cflMessage(
        'carriers.carrier_shipment_delivered',
        ['shipment_id' => $shipmentId, 'delivered_at' => '2026-12-01T15:30:00+00:00'],
    ));

    expect(DB::table('shipment_legs')->where('id', $ownLeg)->value('status'))->toBe('in_transit');
});

it('ignora un evento que no es carriers.carrier_shipment_delivered', function (): void {
    $shipmentId = Uuid::generate()->value;
    $carrierLeg = cflLeg($shipmentId, 1, 'third_party', 'in_transit', Uuid::generate()->value);

    (new CloseFinalLegOnCarrierDelivery($this->connection))->dispatch(cflMessage(
        'carriers.carrier_trip_arrived',
        ['shipment_id' => $shipmentId, 'delivered_at' => '2026-12-01T15:30:00+00:00'],
    ));

    expect(DB::table('shipment_legs')->where('id', $carrierLeg)->value('status'))->toBe('in_transit');
});
