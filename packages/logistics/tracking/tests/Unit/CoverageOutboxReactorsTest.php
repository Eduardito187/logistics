<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Tracking\Application\Command\AdvanceTracking\AdvanceTracking;
use Logistics\Tracking\Application\Command\SyncRouteStops\SyncRouteStops;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;
use Logistics\Tracking\Infrastructure\Outbox\DeliverShipmentOnCarrierDelivery;
use Logistics\Tracking\Infrastructure\Outbox\DeliverShipmentOnCustomerPickup;
use Logistics\Tracking\Infrastructure\Outbox\HandToCarrierOnCarrierTripStarted;
use Logistics\Tracking\Infrastructure\Outbox\HandToCarrierOnShipmentHandoff;
use Logistics\Tracking\Infrastructure\Outbox\SyncRouteStopsOnRouteChange;

/**
 * Cobertura de los reactores outbox del contexto tracking (Patrón C del brief): cada reactor FILTRA por
 * nombre de evento y, si corresponde, despacha el comando de aplicación. Tests PUROS (sin BD) con un
 * CommandBus en memoria que captura lo despachado; se verifica tanto el happy-path como que se ignora un
 * evento ajeno y los payloads inválidos.
 */

/**
 * Bus en memoria: guarda los comandos despachados para afirmarlos.
 */
function trackingReactorBus(): CommandBus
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
 * Construye un mensaje outbox de prueba con el nombre de evento y el payload dados.
 *
 * @param array<string, mixed> $payload
 */
function trackingMessage(string $eventName, array $payload, string $aggregateId = 'route-agg'): OutboxMessage
{
    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'tracking.test',
        $aggregateId,
        $eventName,
        $payload,
        OutboxStatus::Pending,
        0,
        new DateTimeImmutable,
        new DateTimeImmutable,
        null,
        null,
    );
}

// --- DeliverShipmentOnCarrierDelivery ---

it('avanza a ENTREGADO cuando el transportista entrega el envío', function (): void {
    $bus = trackingReactorBus();
    $reactor = new DeliverShipmentOnCarrierDelivery($bus);

    $reactor->dispatch(trackingMessage('carriers.carrier_shipment_delivered', [
        'shipment_id' => ' ship-1 ',
        'delivered_at' => '2026-11-10T20:30:00+00:00',
    ]));

    expect($bus->dispatched)->toHaveCount(1);
    $command = $bus->dispatched[0];
    expect($command)->toBeInstanceOf(AdvanceTracking::class)
        ->and($command->status)->toBe(VisibleStatus::Delivered)
        ->and($command->shipmentId)->toBe('ship-1')
        ->and($command->occurredAt)->toBe('2026-11-10T20:30:00+00:00');
});

it('ignora un evento ajeno y un shipment_id vacío en la entrega del transportista', function (): void {
    $bus = trackingReactorBus();
    $reactor = new DeliverShipmentOnCarrierDelivery($bus);

    $reactor->dispatch(trackingMessage('carriers.algo_mas', ['shipment_id' => 'ship-1']));
    $reactor->dispatch(trackingMessage('carriers.carrier_shipment_delivered', ['shipment_id' => '   ']));
    $reactor->dispatch(trackingMessage('carriers.carrier_shipment_delivered', []));

    expect($bus->dispatched)->toBe([]);
});

it('usa delivered_at nulo cuando no es un string', function (): void {
    $bus = trackingReactorBus();
    $reactor = new DeliverShipmentOnCarrierDelivery($bus);

    $reactor->dispatch(trackingMessage('carriers.carrier_shipment_delivered', [
        'shipment_id' => 'ship-1',
        'delivered_at' => 123,
    ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0]->occurredAt)->toBeNull();
});

// --- DeliverShipmentOnCustomerPickup ---

it('avanza a ENTREGADO cuando el cliente retira el envío con su vehículo', function (): void {
    $bus = trackingReactorBus();
    $reactor = new DeliverShipmentOnCustomerPickup($bus);

    $reactor->dispatch(trackingMessage('shipments.shipment_picked_up_by_customer', [
        'shipment_id' => 'ship-9',
        'picked_up_at' => '2026-11-11T09:00:00+00:00',
    ]));

    expect($bus->dispatched)->toHaveCount(1);
    $command = $bus->dispatched[0];
    expect($command)->toBeInstanceOf(AdvanceTracking::class)
        ->and($command->status)->toBe(VisibleStatus::Delivered)
        ->and($command->shipmentId)->toBe('ship-9')
        ->and($command->occurredAt)->toBe('2026-11-11T09:00:00+00:00');
});

it('ignora un evento ajeno al retiro del cliente', function (): void {
    $bus = trackingReactorBus();
    $reactor = new DeliverShipmentOnCustomerPickup($bus);

    $reactor->dispatch(trackingMessage('shipments.otro_evento', ['shipment_id' => 'ship-9']));
    $reactor->dispatch(trackingMessage('shipments.shipment_picked_up_by_customer', ['shipment_id' => '']));

    expect($bus->dispatched)->toBe([]);
});

// --- HandToCarrierOnCarrierTripStarted ---

it('entrega a la transportadora cada envío del viaje iniciado', function (): void {
    $bus = trackingReactorBus();
    $reactor = new HandToCarrierOnCarrierTripStarted($bus);

    $reactor->dispatch(trackingMessage('carriers.carrier_trip_started', [
        'shipment_ids' => ['ship-a', ' ship-b ', '', 42, 'ship-c'],
    ]));

    expect($bus->dispatched)->toHaveCount(3);
    expect($bus->dispatched[0]->status)->toBe(VisibleStatus::HandedToCarrier)
        ->and($bus->dispatched[0]->shipmentId)->toBe('ship-a')
        ->and($bus->dispatched[1]->shipmentId)->toBe('ship-b')
        ->and($bus->dispatched[2]->shipmentId)->toBe('ship-c');
});

it('ignora el inicio de viaje sin lista de envíos o con evento ajeno', function (): void {
    $bus = trackingReactorBus();
    $reactor = new HandToCarrierOnCarrierTripStarted($bus);

    $reactor->dispatch(trackingMessage('carriers.otro', ['shipment_ids' => ['ship-a']]));
    $reactor->dispatch(trackingMessage('carriers.carrier_trip_started', ['shipment_ids' => 'no-es-array']));
    $reactor->dispatch(trackingMessage('carriers.carrier_trip_started', []));

    expect($bus->dispatched)->toBe([]);
});

// --- HandToCarrierOnShipmentHandoff ---

it('entrega a la transportadora cuando nuestro lado hace el handoff', function (): void {
    $bus = trackingReactorBus();
    $reactor = new HandToCarrierOnShipmentHandoff($bus);

    $reactor->dispatch(trackingMessage('execution.shipment_handed_to_carrier', [
        'shipment_id' => ' ship-x ',
    ]));

    expect($bus->dispatched)->toHaveCount(1);
    expect($bus->dispatched[0])->toBeInstanceOf(AdvanceTracking::class)
        ->and($bus->dispatched[0]->status)->toBe(VisibleStatus::HandedToCarrier)
        ->and($bus->dispatched[0]->shipmentId)->toBe('ship-x');
});

it('ignora el handoff con evento ajeno o sin shipment_id', function (): void {
    $bus = trackingReactorBus();
    $reactor = new HandToCarrierOnShipmentHandoff($bus);

    $reactor->dispatch(trackingMessage('execution.otro', ['shipment_id' => 'ship-x']));
    $reactor->dispatch(trackingMessage('execution.shipment_handed_to_carrier', ['shipment_id' => '  ']));

    expect($bus->dispatched)->toBe([]);
});

// --- SyncRouteStopsOnRouteChange ---

it('sincroniza las paradas al armarse la ruta usando route_id del payload', function (): void {
    $bus = trackingReactorBus();
    $reactor = new SyncRouteStopsOnRouteChange($bus);

    $reactor->dispatch(trackingMessage('execution.driver_route_assembled', [
        'route_id' => 'route-123',
    ]));

    expect($bus->dispatched)->toHaveCount(1);
    $command = $bus->dispatched[0];
    expect($command)->toBeInstanceOf(SyncRouteStops::class)
        ->and($command->routeId)->toBe('route-123')
        ->and($command->detachedShipmentId)->toBeNull();
});

it('cae al aggregateId cuando el payload no trae route_id', function (): void {
    $bus = trackingReactorBus();
    $reactor = new SyncRouteStopsOnRouteChange($bus);

    $reactor->dispatch(trackingMessage('execution.route_stop_attached', [], 'route-agg-7'));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0]->routeId)->toBe('route-agg-7');
});

it('informa el envío desacoplado al quitarse una parada', function (): void {
    $bus = trackingReactorBus();
    $reactor = new SyncRouteStopsOnRouteChange($bus);

    $reactor->dispatch(trackingMessage('execution.route_stop_detached', [
        'route_id' => 'route-123',
        'shipment_id' => 'ship-out',
    ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0]->detachedShipmentId)->toBe('ship-out');
});

it('ignora un evento que no cambia la ruta', function (): void {
    $bus = trackingReactorBus();
    $reactor = new SyncRouteStopsOnRouteChange($bus);

    $reactor->dispatch(trackingMessage('execution.algo_distinto', ['route_id' => 'route-123']));

    expect($bus->dispatched)->toBe([]);
});
