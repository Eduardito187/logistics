<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Tracking\Application\Command\AdvanceTracking\AdvanceTracking;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;
use Logistics\Tracking\Infrastructure\Outbox\DeliverShipmentOnCarrierDelivery;

// Reactor outbox: `carriers.carrier_shipment_delivered` → AdvanceTracking(Delivered) por `shipment_id`,
// con el `delivered_at` del hecho como momento. Unitario: bus falso que captura los comandos.

/**
 * Bus falso que acumula los comandos despachados, para aseverar qué se envió sin tocar la base.
 */
function deliverCarrierBus(): CommandBus
{
    return new class implements CommandBus
    {
        /** @var list<Command> */
        public array $dispatched = [];

        public function dispatch(Command $command): void
        {
            $this->dispatched[] = $command;
        }
    };
}

/**
 * @param array<string, mixed> $payload
 */
function deliverCarrierMessage(string $event, array $payload): OutboxMessage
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

it('despacha AdvanceTracking(Delivered) con el shipment y el delivered_at del payload', function (): void {
    $bus = deliverCarrierBus();
    $shipment = (string) Uuid::generate()->value;
    $deliveredAt = '2026-12-01T15:30:00-04:00';

    (new DeliverShipmentOnCarrierDelivery($bus))->dispatch(deliverCarrierMessage(
        'carriers.carrier_shipment_delivered',
        [
            'shipment_id' => $shipment,
            'carrier_id' => (string) Uuid::generate()->value,
            'trip_id' => (string) Uuid::generate()->value,
            'delivered_at' => $deliveredAt,
            'evidence_photo_url' => null,
            'evidence_id' => null,
            'actor_id' => (string) Uuid::generate()->value,
        ],
    ));

    expect($bus->dispatched)->toHaveCount(1);
    $command = $bus->dispatched[0];
    expect($command)->toBeInstanceOf(AdvanceTracking::class)
        ->and($command->status)->toBe(VisibleStatus::Delivered)
        ->and($command->shipmentId)->toBe($shipment)
        ->and($command->occurredAt)->toBe($deliveredAt);
});

it('ignora un evento que no es carriers.carrier_shipment_delivered', function (): void {
    $bus = deliverCarrierBus();

    (new DeliverShipmentOnCarrierDelivery($bus))->dispatch(deliverCarrierMessage(
        'carriers.carrier_trip_arrived',
        ['shipment_id' => (string) Uuid::generate()->value, 'delivered_at' => '2026-12-01T15:30:00-04:00'],
    ));

    expect($bus->dispatched)->toBeEmpty();
});

it('no despacha nada si falta el shipment_id', function (): void {
    $bus = deliverCarrierBus();

    (new DeliverShipmentOnCarrierDelivery($bus))->dispatch(deliverCarrierMessage(
        'carriers.carrier_shipment_delivered',
        ['delivered_at' => '2026-12-01T15:30:00-04:00'],
    ));

    expect($bus->dispatched)->toBeEmpty();
});
