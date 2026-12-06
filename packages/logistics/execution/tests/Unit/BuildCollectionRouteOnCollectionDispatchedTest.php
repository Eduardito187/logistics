<?php

declare(strict_types=1);

use Logistics\Execution\Application\Command\BuildCollectionRoute\BuildCollectionRoute;
use Logistics\Execution\Infrastructure\Outbox\BuildCollectionRouteOnCollectionDispatched;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Event\DomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;

/*
| Reactor BuildCollectionRouteOnCollectionDispatched (OLA IV — glue): al despacharse una orden de recojo,
| arma la ruta de recojo del camión (BuildCollectionRoute). Se ejercita con un CommandBus que captura lo
| despachado; no toca DB.
*/

const BCROCD_VEHICLE = '0192f0a0-0000-7000-8000-0000000veh01';
const BCROCD_DATE = '2026-12-05';
const BCROCD_CONSOLIDATION = '0192f0a0-0000-7000-8000-00000000cd01';

/**
 * CommandBus que captura los comandos despachados.
 */
function bcrocdBus(): CommandBus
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
 * Envuelve un hecho replenishment.collection_order_dispatched en un OutboxMessage, como lo recibe el reactor.
 *
 * @param array<string, mixed> $payload
 */
function bcrocdOutbox(string $eventName, array $payload): OutboxMessage
{
    $event = new readonly class($eventName, $payload) implements DomainEvent
    {
        /** @param array<string, mixed> $payload */
        public function __construct(
            private string $name,
            private array $payload,
        ) {}

        public function eventId(): Uuid
        {
            return Uuid::generate();
        }

        public function aggregateId(): string
        {
            return 'collection-order-1';
        }

        public function eventName(): string
        {
            return $this->name;
        }

        public function occurredAt(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-05T12:00:00+00:00');
        }

        public function payload(): array
        {
            return $this->payload;
        }
    };

    return OutboxMessage::fromDomainEvent($event, 'replenishment.collection_order', new DateTimeImmutable('2026-12-05T12:00:00+00:00'));
}

it('arma la ruta de recojo al despacharse la orden de recojo', function (): void {
    $bus = bcrocdBus();
    $reactor = new BuildCollectionRouteOnCollectionDispatched($bus);

    $reactor->dispatch(bcrocdOutbox('replenishment.collection_order_dispatched', [
        'collection_order_id' => 'collection-order-1',
        'reference' => 'REC-000045',
        'vehicle_id' => BCROCD_VEHICLE,
        'date' => BCROCD_DATE,
        'pickups' => [
            ['node_id' => 'node-a', 'lat' => -17.78, 'lng' => -63.18, 'address' => 'Comercio A'],
            ['node_id' => 'node-b', 'lat' => null, 'lng' => null, 'address' => null],
        ],
        'consolidation_node_id' => BCROCD_CONSOLIDATION,
        'consolidation_geo' => null,
    ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(BuildCollectionRoute::class);

    /** @var BuildCollectionRoute $command */
    $command = $bus->dispatched[0];
    expect($command->vehicleId)->toBe(BCROCD_VEHICLE)
        ->and($command->date)->toBe(BCROCD_DATE)
        ->and($command->consolidationNodeId)->toBe(BCROCD_CONSOLIDATION)
        ->and($command->consolidationGeo)->toBeNull()
        ->and($command->pickups)->toHaveCount(2)
        ->and($command->pickups[0]['node_id'])->toBe('node-a')
        ->and($command->pickups[0]['lat'])->toBe(-17.78)
        ->and($command->pickups[1]['node_id'])->toBe('node-b')
        ->and($command->pickups[1]['lat'])->toBeNull();
});

it('ignora eventos que no son replenishment.collection_order_dispatched', function (): void {
    $bus = bcrocdBus();
    $reactor = new BuildCollectionRouteOnCollectionDispatched($bus);

    $reactor->dispatch(bcrocdOutbox('replenishment.collection_order_proposed', [
        'vehicle_id' => BCROCD_VEHICLE,
        'date' => BCROCD_DATE,
        'pickups' => [['node_id' => 'node-a']],
        'consolidation_node_id' => BCROCD_CONSOLIDATION,
    ]));

    expect($bus->dispatched)->toBe([]);
});

it('es tolerante con un payload incompleto (sin vehículo, fecha, consolidación ni paradas)', function (): void {
    $bus = bcrocdBus();
    $reactor = new BuildCollectionRouteOnCollectionDispatched($bus);

    // Sin vehículo.
    $reactor->dispatch(bcrocdOutbox('replenishment.collection_order_dispatched', [
        'date' => BCROCD_DATE,
        'pickups' => [['node_id' => 'node-a']],
        'consolidation_node_id' => BCROCD_CONSOLIDATION,
    ]));
    // Sin paradas válidas.
    $reactor->dispatch(bcrocdOutbox('replenishment.collection_order_dispatched', [
        'vehicle_id' => BCROCD_VEHICLE,
        'date' => BCROCD_DATE,
        'pickups' => [['node_id' => '']],
        'consolidation_node_id' => BCROCD_CONSOLIDATION,
    ]));

    expect($bus->dispatched)->toBe([]);
});
