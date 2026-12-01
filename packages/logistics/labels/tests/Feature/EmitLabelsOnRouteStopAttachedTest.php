<?php

declare(strict_types=1);

use Logistics\Labels\Application\Command\EmitOrderLabels\EmitOrderLabels;
use Logistics\Labels\Infrastructure\Outbox\EmitLabelsOnRouteStopAttached;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Reactor outbox: al enganchar el envío a la ruta de un camión (`execution.route_stop_attached`) el pedido
 * queda autorizado y se emiten sus etiquetas solas (idempotente aguas abajo). Cierra el hueco de llegar a la
 * entrega sin etiqueta. Se verifica que despacha EmitOrderLabels con el número de pedido del envío. Contra
 * logistics_test.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * CommandBus falso que captura los comandos despachados (sin ejecutar handlers).
 */
function elrsaFakeBus(): CommandBus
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
function elrsaMessage(string $event, string $aggregateId, array $payload): OutboxMessage
{
    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'test.aggregate',
        $aggregateId,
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

it('emite las etiquetas del pedido al engancharse el envío a una ruta (por order_reference)', function (): void {
    $shipment = ShipmentRecord::factory()->create([
        'external_id' => 'RSA-EMIT-01',
        'order_reference' => 'RSA-EMIT-01',
    ]);

    $bus = elrsaFakeBus();
    (new EmitLabelsOnRouteStopAttached($bus))->dispatch(elrsaMessage(
        'execution.route_stop_attached',
        Uuid::generate()->value,
        ['route_id' => Uuid::generate()->value, 'vehicle_id' => Uuid::generate()->value, 'shipment_id' => $shipment->id],
    ));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(EmitOrderLabels::class)
        ->and($bus->dispatched[0]->orderNumber)->toBe('RSA-EMIT-01');
});

it('no emite nada si el evento no es route_stop_attached', function (): void {
    $shipment = ShipmentRecord::factory()->create(['external_id' => 'RSA-EMIT-02', 'order_reference' => 'RSA-EMIT-02']);

    $bus = elrsaFakeBus();
    (new EmitLabelsOnRouteStopAttached($bus))->dispatch(elrsaMessage(
        'execution.route_stop_detached',
        Uuid::generate()->value,
        ['shipment_id' => $shipment->id],
    ));

    expect($bus->dispatched)->toBeEmpty();
});

it('no emite nada si el envío no existe (tolerante)', function (): void {
    $bus = elrsaFakeBus();
    (new EmitLabelsOnRouteStopAttached($bus))->dispatch(elrsaMessage(
        'execution.route_stop_attached',
        Uuid::generate()->value,
        ['shipment_id' => Uuid::generate()->value],
    ));

    expect($bus->dispatched)->toBeEmpty();
});

it('no emite nada si falta el shipment_id en el payload', function (): void {
    $bus = elrsaFakeBus();
    (new EmitLabelsOnRouteStopAttached($bus))->dispatch(elrsaMessage(
        'execution.route_stop_attached',
        Uuid::generate()->value,
        ['route_id' => Uuid::generate()->value],
    ));

    expect($bus->dispatched)->toBeEmpty();
});
