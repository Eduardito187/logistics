<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Event\DomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Infrastructure\Outbox\BuildTransferShipmentOnSupplyApproved;

/*
| Reactor BuildTransferShipmentOnSupplyApproved (OLA IV — glue): al aprobarse una orden de
| abastecimiento, crea el envío de TRASPASO (ReceiveShipment, source transfer). Se ejercita con un
| CommandBus que captura lo despachado; no toca DB.
*/

const BTSSA_REFERENCE = 'REP-000123';
const BTSSA_ORIGIN = '0192f0a0-0000-7000-8000-00000000cd01';
const BTSSA_DESTINATION = '0192f0a0-0000-7000-8000-00000store01';

/**
 * CommandBus que captura los comandos despachados.
 */
function btssaBus(): CommandBus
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
 * Envuelve un hecho replenishment.supply_order_approved en un OutboxMessage, como lo recibe el reactor.
 *
 * @param array<string, mixed> $payload
 */
function btssaOutbox(string $eventName, array $payload): OutboxMessage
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
            return 'supply-order-1';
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

    return OutboxMessage::fromDomainEvent($event, 'replenishment.supply_order', new DateTimeImmutable('2026-12-05T12:00:00+00:00'));
}

it('crea el envío de traspaso al aprobarse la orden de abastecimiento', function (): void {
    $bus = btssaBus();
    $reactor = new BuildTransferShipmentOnSupplyApproved($bus);

    $reactor->dispatch(btssaOutbox('replenishment.supply_order_approved', [
        'supply_order_id' => 'supply-order-1',
        'reference' => BTSSA_REFERENCE,
        'origin_node_id' => BTSSA_ORIGIN,
        'destination_node_id' => BTSSA_DESTINATION,
        'lines' => [
            ['sku' => 'SKU-1', 'quantity' => 3],
            ['sku' => 'SKU-2', 'quantity' => 1],
        ],
    ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(ReceiveShipment::class);

    /** @var ReceiveShipment $command */
    $command = $bus->dispatched[0];
    expect($command->source)->toBe('transfer')
        ->and($command->externalId)->toBe(BTSSA_REFERENCE)
        ->and($command->originNodeId)->toBe(BTSSA_ORIGIN)
        ->and($command->destinationNodeId)->toBe(BTSSA_DESTINATION)
        ->and($command->lines)->toHaveCount(2)
        ->and($command->lines[0]->sku)->toBe('SKU-1')
        ->and($command->lines[0]->quantity)->toBe(3)
        ->and($command->lines[0]->price)->toBeNull()
        ->and($command->customerName)->not->toBe('')
        ->and($command->addressText)->not->toBe('');
});

it('ignora eventos que no son replenishment.supply_order_approved', function (): void {
    $bus = btssaBus();
    $reactor = new BuildTransferShipmentOnSupplyApproved($bus);

    $reactor->dispatch(btssaOutbox('replenishment.supply_order_proposed', [
        'reference' => BTSSA_REFERENCE,
        'destination_node_id' => BTSSA_DESTINATION,
        'lines' => [['sku' => 'SKU-1', 'quantity' => 1]],
    ]));

    expect($bus->dispatched)->toBe([]);
});

it('es tolerante con un payload incompleto (sin referencia, destino ni líneas)', function (): void {
    $bus = btssaBus();
    $reactor = new BuildTransferShipmentOnSupplyApproved($bus);

    // Sin referencia.
    $reactor->dispatch(btssaOutbox('replenishment.supply_order_approved', [
        'destination_node_id' => BTSSA_DESTINATION,
        'lines' => [['sku' => 'SKU-1', 'quantity' => 1]],
    ]));
    // Sin nodo destino.
    $reactor->dispatch(btssaOutbox('replenishment.supply_order_approved', [
        'reference' => BTSSA_REFERENCE,
        'lines' => [['sku' => 'SKU-1', 'quantity' => 1]],
    ]));
    // Sin líneas válidas.
    $reactor->dispatch(btssaOutbox('replenishment.supply_order_approved', [
        'reference' => BTSSA_REFERENCE,
        'destination_node_id' => BTSSA_DESTINATION,
        'lines' => [['sku' => '', 'quantity' => 0]],
    ]));

    expect($bus->dispatched)->toBe([]);
});
