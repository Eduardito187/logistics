<?php

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Outbox\CloseFinalLegOnShipmentDelivered;

/*
| Reactor `execution.shipment_delivered` → cierra el ÚLTIMO tramo de flota PROPIA del envío con la hora de la
| entrega al cliente. Idempotente y tolerante. NO toca el tramo tercerizado (ese lo cierra el reactor de
| carriers), así que no hay doble cierre. Contra PostgreSQL (base logistics_test): escribe sobre
| `shipment_legs` por el query builder real.
*/

beforeEach(function (): void {
    $this->connection = app(ConnectionInterface::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Inserta un tramo del envío con los campos mínimos y devuelve su id. */
function cfsdLeg(string $shipmentId, int $seq, string $haulageMode, string $status, ?string $carrierId = null): string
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
function cfsdMessage(string $event, array $payload): OutboxMessage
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

it('cierra el último tramo propio con la hora de entrega (CD→tienda→cliente, tramo final own_fleet)', function (): void {
    $shipmentId = Uuid::generate()->value;
    $occurredAt = '2026-12-01T18:45:00+00:00';

    // Itinerario C2: CD→Tienda (cerrado) y Tienda→cliente (abierto, propio).
    $firstLeg = cfsdLeg($shipmentId, 1, 'own_fleet', 'closed');
    $finalLeg = cfsdLeg($shipmentId, 2, 'own_fleet', 'in_transit');

    (new CloseFinalLegOnShipmentDelivered($this->connection))->dispatch(cfsdMessage(
        'execution.shipment_delivered',
        [
            'delivery_id' => Uuid::generate()->value,
            'shipment_id' => $shipmentId,
            'confirmation' => 'QR',
            'photo_url' => null,
            'occurred_at' => $occurredAt,
        ],
    ));

    $closed = DB::table('shipment_legs')->where('id', $finalLeg)->first();
    $first = DB::table('shipment_legs')->where('id', $firstLeg)->first();

    expect($closed?->status)->toBe('closed')
        ->and($closed?->arrived_at)->not->toBeNull()
        ->and($first?->status)->toBe('closed');
});

it('es idempotente: reaplicar no cambia la hora ya grabada', function (): void {
    $shipmentId = Uuid::generate()->value;
    $finalLeg = cfsdLeg($shipmentId, 1, 'own_fleet', 'in_transit');

    $reactor = new CloseFinalLegOnShipmentDelivered($this->connection);
    $reactor->dispatch(cfsdMessage('execution.shipment_delivered', [
        'shipment_id' => $shipmentId,
        'occurred_at' => '2026-12-01T18:45:00+00:00',
    ]));
    $firstArrival = DB::table('shipment_legs')->where('id', $finalLeg)->value('arrived_at');

    $reactor->dispatch(cfsdMessage('execution.shipment_delivered', [
        'shipment_id' => $shipmentId,
        'occurred_at' => '2026-12-02T09:00:00+00:00',
    ]));
    $secondArrival = DB::table('shipment_legs')->where('id', $finalLeg)->value('arrived_at');

    expect($secondArrival)->toBe($firstArrival);
});

it('no toca el tramo final tercerizado (lo cierra el reactor de carriers): sin doble cierre', function (): void {
    $shipmentId = Uuid::generate()->value;

    // Itinerario C5: CD→agencia (propio, cerrado) y agencia→cliente (tercerizado, abierto).
    $ownLeg = cfsdLeg($shipmentId, 1, 'own_fleet', 'closed');
    $carrierLeg = cfsdLeg($shipmentId, 2, 'third_party', 'in_transit', Uuid::generate()->value);

    (new CloseFinalLegOnShipmentDelivered($this->connection))->dispatch(cfsdMessage(
        'execution.shipment_delivered',
        ['shipment_id' => $shipmentId, 'occurred_at' => '2026-12-01T18:45:00+00:00'],
    ));

    // El tramo tercerizado sigue intacto (no es own_fleet); el propio ya estaba cerrado.
    expect(DB::table('shipment_legs')->where('id', $carrierLeg)->value('status'))->toBe('in_transit')
        ->and(DB::table('shipment_legs')->where('id', $ownLeg)->value('status'))->toBe('closed');
});

it('no hace nada si el envío no tiene tramo propio (tolerante)', function (): void {
    $shipmentId = Uuid::generate()->value;
    $carrierLeg = cfsdLeg($shipmentId, 1, 'third_party', 'in_transit', Uuid::generate()->value);

    (new CloseFinalLegOnShipmentDelivered($this->connection))->dispatch(cfsdMessage(
        'execution.shipment_delivered',
        ['shipment_id' => $shipmentId, 'occurred_at' => '2026-12-01T18:45:00+00:00'],
    ));

    expect(DB::table('shipment_legs')->where('id', $carrierLeg)->value('status'))->toBe('in_transit');
});

it('ignora un evento que no es execution.shipment_delivered', function (): void {
    $shipmentId = Uuid::generate()->value;
    $finalLeg = cfsdLeg($shipmentId, 1, 'own_fleet', 'in_transit');

    (new CloseFinalLegOnShipmentDelivered($this->connection))->dispatch(cfsdMessage(
        'execution.shipment_departed',
        ['shipment_id' => $shipmentId, 'occurred_at' => '2026-12-01T18:45:00+00:00'],
    ));

    expect(DB::table('shipment_legs')->where('id', $finalLeg)->value('status'))->toBe('in_transit');
});
