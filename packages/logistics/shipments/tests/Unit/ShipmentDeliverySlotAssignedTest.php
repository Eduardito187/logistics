<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Domain\Event\ShipmentDeliverySlotAssigned;

// Datos de la franja de entrega reutilizados por los casos.
const SLOT_DATE = '2026-11-12';
const SLOT_FROM = '08:00';
const SLOT_TO = '12:00';

/**
 * Evento de dominio: al envío se le asignó (o se le cambió) la franja de entrega comprometida.
 */
it('expone el id del envío, el día y la ventana horaria', function (): void {
    $event = new ShipmentDeliverySlotAssigned('ship-1', SLOT_DATE, SLOT_FROM, SLOT_TO);

    expect($event->aggregateId())->toBe('ship-1')
        ->and($event->deliveryDate)->toBe(SLOT_DATE)
        ->and($event->windowStart)->toBe(SLOT_FROM)
        ->and($event->windowEnd)->toBe(SLOT_TO);
});

it('nombra el evento y arma el payload con el id del agregado', function (): void {
    $event = new ShipmentDeliverySlotAssigned('ship-1', SLOT_DATE, SLOT_FROM, SLOT_TO);

    expect($event->eventName())->toBe('shipments.shipment_delivery_slot_assigned')
        ->and($event->payload())->toBe([
            'shipment_id' => 'ship-1',
            'delivery_date' => SLOT_DATE,
            'window_start' => SLOT_FROM,
            'window_end' => SLOT_TO,
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new ShipmentDeliverySlotAssigned('ship-1', SLOT_DATE, SLOT_FROM, SLOT_TO);

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
