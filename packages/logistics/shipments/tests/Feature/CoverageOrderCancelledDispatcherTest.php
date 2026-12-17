<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\ValueObject\OrderSource;
use Logistics\Shipments\Domain\ValueObject\ShipmentId;
use Logistics\Shipments\Domain\ValueObject\ShipmentStatus;
use Logistics\Shipments\Domain\ValueObject\SourceReference;
use Logistics\Shipments\Infrastructure\Dispatch\OrderCancelledFulfillmentDispatcher;

/*
| Reactor orders → logística (ADR 020 §2): ante `orders.order_cancelled` reacciona según la etapa del envío
| de esa orden (buscado por el par 'commerce'+order_id). Pre-despacho (Received/Planned) → CancelShipment.
| Adaptador de integración: solo habla por Commands del CommandBus. Contra PostgreSQL (base logistics_test).
*/

beforeEach(function (): void {
    $this->dispatcher = app(OrderCancelledFulfillmentDispatcher::class);
    $this->shipments = app(ShipmentRepository::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Siembra un pedido de comercio (source 'commerce') y devuelve su id interno y su order_id externo. */
function seedCommerceOrder(string $orderId): string
{
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'commerce',
        externalId: $orderId,
        customerName: 'Cliente Comercio',
        addressText: 'Av. Ballivián 100, La Paz',
        addressReference: null,
        lat: -16.5,
        lng: -68.15,
        lines: [new ShipmentLineInput('SKU-COM-1', 'Lavadora', 1)],
    ));

    $shipment = app(ShipmentRepository::class)->findBySourceReference(
        SourceReference::of(OrderSource::Commerce, $orderId),
    );

    return $shipment?->id()->toString() ?? throw new RuntimeException("envío no encontrado: {$orderId}");
}

/** @param array<string, mixed> $payload */
function ocfdMessage(string $event, array $payload): OutboxMessage
{
    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'orders.order',
        (string) ($payload['order_id'] ?? Uuid::generate()->value),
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

it('anula el envío pre-despacho de la orden cancelada (Received → Cancelled)', function (): void {
    $orderId = 'COM-'.uniqid();
    $id = seedCommerceOrder($orderId);

    $this->dispatcher->dispatch(ocfdMessage('orders.order_cancelled', ['order_id' => $orderId]));

    expect($this->shipments->findById(ShipmentId::fromString($id))->status())
        ->toBe(ShipmentStatus::Cancelled);
});

it('es no-op cuando la orden no tiene envío (impaga, nunca entró a fulfillment)', function (): void {
    // No lanza y no deja efecto: simplemente no encuentra envío por el par 'commerce'+order_id.
    $this->dispatcher->dispatch(ocfdMessage('orders.order_cancelled', ['order_id' => 'COM-SINENVIO-'.uniqid()]));

    expect(true)->toBeTrue();
});

it('ignora un evento que no es orders.order_cancelled', function (): void {
    $orderId = 'COM-IGN-'.uniqid();
    $id = seedCommerceOrder($orderId);

    $this->dispatcher->dispatch(ocfdMessage('orders.order_paid', ['order_id' => $orderId]));

    expect($this->shipments->findById(ShipmentId::fromString($id))->status())
        ->not->toBe(ShipmentStatus::Cancelled);
});

it('es no-op con un order_id ausente o vacío en el payload', function (): void {
    $this->dispatcher->dispatch(ocfdMessage('orders.order_cancelled', ['order_id' => '']));

    expect(true)->toBeTrue();
});
