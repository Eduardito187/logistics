<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Domain\Event\ShipmentDeliverySlotAssigned;

/**
 * Evento de dominio: al envío se le asignó (o se le cambió) la franja de entrega comprometida.
 */
it('expone el id del envío, el día y la ventana horaria', function (): void {
    $event = new ShipmentDeliverySlotAssigned('ship-1', '2026-11-12', '08:00', '12:00');

    expect($event->aggregateId())->toBe('ship-1')
        ->and($event->deliveryDate)->toBe('2026-11-12')
        ->and($event->windowStart)->toBe('08:00')
        ->and($event->windowEnd)->toBe('12:00');
});

it('nombra el evento y arma el payload con el id del agregado', function (): void {
    $event = new ShipmentDeliverySlotAssigned('ship-1', '2026-11-12', '08:00', '12:00');

    expect($event->eventName())->toBe('shipments.shipment_delivery_slot_assigned')
        ->and($event->payload())->toBe([
            'shipment_id' => 'ship-1',
            'delivery_date' => '2026-11-12',
            'window_start' => '08:00',
            'window_end' => '12:00',
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new ShipmentDeliverySlotAssigned('ship-1', '2026-11-12', '08:00', '12:00');

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
