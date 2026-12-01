<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Infrastructure\Dispatch\AlertSupervisorOnDispatchWithoutLabels;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Reactor outbox: si un envío SALE en ruta (`execution.shipment_departed`) sin etiquetas, avisa al supervisor
 * (SupervisorIncident). No bloquea. Red de seguridad. Contra logistics_test.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function aswlFakeBus(): CommandBus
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

function aswlReactor(CommandBus $bus): AlertSupervisorOnDispatchWithoutLabels
{
    return new AlertSupervisorOnDispatchWithoutLabels(
        app(NotificationRepository::class),
        $bus,
        'supervisor@dismac.test',
        null,
    );
}

/**
 * @param array<string, mixed> $payload
 */
function aswlMessage(string $event, array $payload): OutboxMessage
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

it('avisa al supervisor cuando el envío sale sin etiquetas', function (): void {
    $shipment = ShipmentRecord::factory()->create(['external_id' => 'ASWL-01', 'order_reference' => 'ASWL-01']);

    $bus = aswlFakeBus();
    aswlReactor($bus)->dispatch(aswlMessage('execution.shipment_departed', [
        'delivery_id' => Uuid::generate()->value,
        'shipment_id' => $shipment->id,
        'vehicle_id' => Uuid::generate()->value,
    ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(QueueNotification::class)
        ->and($bus->dispatched[0]->shipmentId)->toBe($shipment->id)
        ->and($bus->dispatched[0]->messageType)->toBe(MessageType::SupervisorIncident->value);
});

it('NO avisa si el pedido tiene etiquetas', function (): void {
    $shipment = ShipmentRecord::factory()->create(['external_id' => 'ASWL-02', 'order_reference' => 'ASWL-02']);
    DB::table('labels_emitted')->insert([
        'id' => Uuid::generate()->value,
        'order_id' => 'ASWL-02',
        'label_id' => Uuid::generate()->value,
        'key_id' => 0,
        'zpl' => '^XA^XZ',
        'signed_json' => '{}',
        'created_at' => now(),
    ]);

    $bus = aswlFakeBus();
    aswlReactor($bus)->dispatch(aswlMessage('execution.shipment_departed', ['shipment_id' => $shipment->id]));

    expect($bus->dispatched)->toBeEmpty();
});

it('ignora un evento que no es shipment_departed', function (): void {
    $shipment = ShipmentRecord::factory()->create(['external_id' => 'ASWL-03', 'order_reference' => 'ASWL-03']);

    $bus = aswlFakeBus();
    aswlReactor($bus)->dispatch(aswlMessage('execution.shipment_delivered', ['shipment_id' => $shipment->id]));

    expect($bus->dispatched)->toBeEmpty();
});
