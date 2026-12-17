<?php

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Outbox\CloseLegOnShipmentLegClosed;

/*
| Reactor `execution.shipment_leg_closed` → el contexto dueño de los tramos cierra el tramo alcanzado (con su
| arrived_at) y arranca (in_transit) el siguiente tramo pendiente. Idempotente por (shipment_id, seq) y
| tolerante a datos malformados. Contra PostgreSQL (base logistics_test): escribe sobre `shipment_legs`.
*/

beforeEach(function (): void {
    $this->connection = app(ConnectionInterface::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Inserta un tramo del envío con los campos mínimos y devuelve su id. */
function clslcLeg(string $shipmentId, int $seq, string $status): string
{
    $id = Uuid::generate()->value;
    DB::table('shipment_legs')->insert([
        'id' => $id,
        'shipment_id' => $shipmentId,
        'seq' => $seq,
        'haulage_mode' => 'own_fleet',
        'carrier_id' => null,
        'status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/** @param array<string, mixed> $payload */
function clslcMessage(string $event, array $payload): OutboxMessage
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

it('cierra el tramo alcanzado y arranca el siguiente pendiente', function (): void {
    $shipmentId = Uuid::generate()->value;
    $occurredAt = '2026-12-01T12:00:00+00:00';

    $leg1 = clslcLeg($shipmentId, 1, 'in_transit');
    $leg2 = clslcLeg($shipmentId, 2, 'pending');

    (new CloseLegOnShipmentLegClosed($this->connection))->dispatch(clslcMessage(
        'execution.shipment_leg_closed',
        ['shipment_id' => $shipmentId, 'seq' => 1, 'occurred_at' => $occurredAt],
    ));

    $closed = DB::table('shipment_legs')->where('id', $leg1)->first();
    $next = DB::table('shipment_legs')->where('id', $leg2)->first();

    expect($closed?->status)->toBe('closed')
        ->and($closed?->arrived_at)->not->toBeNull()
        ->and($next?->status)->toBe('in_transit')
        ->and($next?->departed_at)->not->toBeNull();
});

it('no arranca un siguiente tramo que no está pendiente', function (): void {
    $shipmentId = Uuid::generate()->value;

    $leg1 = clslcLeg($shipmentId, 1, 'in_transit');
    $leg2 = clslcLeg($shipmentId, 2, 'closed');

    (new CloseLegOnShipmentLegClosed($this->connection))->dispatch(clslcMessage(
        'execution.shipment_leg_closed',
        ['shipment_id' => $shipmentId, 'seq' => 1, 'occurred_at' => '2026-12-01T12:00:00+00:00'],
    ));

    expect(DB::table('shipment_legs')->where('id', $leg1)->value('status'))->toBe('closed')
        ->and(DB::table('shipment_legs')->where('id', $leg2)->value('status'))->toBe('closed');
});

it('ignora un evento que no es execution.shipment_leg_closed', function (): void {
    $shipmentId = Uuid::generate()->value;
    $leg1 = clslcLeg($shipmentId, 1, 'in_transit');

    (new CloseLegOnShipmentLegClosed($this->connection))->dispatch(clslcMessage(
        'execution.shipment_departed',
        ['shipment_id' => $shipmentId, 'seq' => 1, 'occurred_at' => '2026-12-01T12:00:00+00:00'],
    ));

    expect(DB::table('shipment_legs')->where('id', $leg1)->value('status'))->toBe('in_transit');
});

it('no hace nada con un payload malformado (seq no numérico)', function (): void {
    $shipmentId = Uuid::generate()->value;
    $leg1 = clslcLeg($shipmentId, 1, 'in_transit');

    (new CloseLegOnShipmentLegClosed($this->connection))->dispatch(clslcMessage(
        'execution.shipment_leg_closed',
        ['shipment_id' => $shipmentId, 'seq' => 'no-numerico'],
    ));

    expect(DB::table('shipment_legs')->where('id', $leg1)->value('status'))->toBe('in_transit');
});
