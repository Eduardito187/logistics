<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Command\BuildShipmentItinerary\BuildShipmentItinerary;
use Logistics\Shipments\Infrastructure\Outbox\BuildItineraryOnShipmentReceived;

/**
 * Cobertura del reactor outbox que arma el itinerario al recibir un envío. Test PURO con un CommandBus
 * espía: verifica que ante `shipments.shipment_received` despacha BuildShipmentItinerary con el shipment_id
 * del payload, que ignora otros eventos y que es best-effort (traga la excepción del bus).
 */
/** @param array<string, mixed> $payload */
function buildItineraryMessage(string $event, array $payload): OutboxMessage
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

/** CommandBus espía que acumula los comandos despachados y puede simular un fallo. */
function spyBus(bool $throws = false): CommandBus
{
    return new class($throws) implements CommandBus
    {
        /** @var array<int, Command> */
        public array $dispatched = [];

        public function __construct(private bool $throws) {}

        public function dispatch(Command $command): void
        {
            $this->dispatched[] = $command;
            if ($this->throws) {
                throw new RuntimeException('falla al construir el itinerario');
            }
        }
    };
}

it('despacha BuildShipmentItinerary con el shipment_id del payload', function (): void {
    $bus = spyBus();

    (new BuildItineraryOnShipmentReceived($bus))->dispatch(buildItineraryMessage(
        'shipments.shipment_received',
        ['shipment_id' => '01920000-0000-7000-8000-000000000001'],
    ));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(BuildShipmentItinerary::class)
        ->and($bus->dispatched[0]->shipmentId)->toBe('01920000-0000-7000-8000-000000000001');
});

it('ignora los eventos que no son shipments.shipment_received', function (): void {
    $bus = spyBus();

    (new BuildItineraryOnShipmentReceived($bus))->dispatch(buildItineraryMessage(
        'shipments.shipment_delivered',
        ['shipment_id' => 'x'],
    ));

    expect($bus->dispatched)->toBeEmpty();
});

it('es best-effort: traga la excepción del bus sin propagarla', function (): void {
    $bus = spyBus(throws: true);

    (new BuildItineraryOnShipmentReceived($bus))->dispatch(buildItineraryMessage(
        'shipments.shipment_received',
        ['shipment_id' => '01920000-0000-7000-8000-000000000002'],
    ));

    // No llega acá si la excepción se propaga.
    expect($bus->dispatched)->toHaveCount(1);
});
