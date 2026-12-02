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
use Logistics\Tracking\Infrastructure\Outbox\CoordinateArrivalOnCarrierTripArrived;

// Reactor outbox: `carriers.carrier_trip_arrived` → AdvanceTracking(AtDestinationCoordinating) por cada
// `shipment_id` de la carga, con el `arrived_at` del hecho como momento. Unitario: bus falso que captura.

/**
 * Bus falso que acumula los comandos despachados, para aseverar qué se envió sin tocar la base.
 */
function arrivalCarrierBus(): CommandBus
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
function arrivalCarrierMessage(string $event, array $payload): OutboxMessage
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

it('despacha AdvanceTracking(AtDestinationCoordinating) por cada envío con el arrived_at del payload', function (): void {
    $bus = arrivalCarrierBus();
    $shipmentA = (string) Uuid::generate()->value;
    $shipmentB = (string) Uuid::generate()->value;
    $arrivedAt = '2026-12-01T09:15:00-04:00';

    (new CoordinateArrivalOnCarrierTripArrived($bus))->dispatch(arrivalCarrierMessage(
        'carriers.carrier_trip_arrived',
        [
            'carrier_id' => (string) Uuid::generate()->value,
            'trip_id' => (string) Uuid::generate()->value,
            'destination_municipality' => null,
            'arrived_at' => $arrivedAt,
            'actor_id' => (string) Uuid::generate()->value,
            'shipment_ids' => [$shipmentA, $shipmentB],
        ],
    ));

    expect($bus->dispatched)->toHaveCount(2);

    foreach ([0 => $shipmentA, 1 => $shipmentB] as $index => $shipment) {
        $command = $bus->dispatched[$index];
        expect($command)->toBeInstanceOf(AdvanceTracking::class)
            ->and($command->status)->toBe(VisibleStatus::AtDestinationCoordinating)
            ->and($command->shipmentId)->toBe($shipment)
            ->and($command->occurredAt)->toBe($arrivedAt);
    }
});

it('saltea los shipment_ids vacíos o no string', function (): void {
    $bus = arrivalCarrierBus();
    $valid = (string) Uuid::generate()->value;

    (new CoordinateArrivalOnCarrierTripArrived($bus))->dispatch(arrivalCarrierMessage(
        'carriers.carrier_trip_arrived',
        ['arrived_at' => '2026-12-01T09:15:00-04:00', 'shipment_ids' => [$valid, '', '   ', 123, null]],
    ));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0]->shipmentId)->toBe($valid);
});

it('ignora un evento que no es carriers.carrier_trip_arrived', function (): void {
    $bus = arrivalCarrierBus();

    (new CoordinateArrivalOnCarrierTripArrived($bus))->dispatch(arrivalCarrierMessage(
        'carriers.carrier_shipment_delivered',
        ['shipment_ids' => [(string) Uuid::generate()->value]],
    ));

    expect($bus->dispatched)->toBeEmpty();
});

it('no despacha nada si shipment_ids no es una lista', function (): void {
    $bus = arrivalCarrierBus();

    (new CoordinateArrivalOnCarrierTripArrived($bus))->dispatch(arrivalCarrierMessage(
        'carriers.carrier_trip_arrived',
        ['arrived_at' => '2026-12-01T09:15:00-04:00'],
    ));

    expect($bus->dispatched)->toBeEmpty();
});
