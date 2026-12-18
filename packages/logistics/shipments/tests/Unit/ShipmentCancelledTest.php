<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Domain\Event\ShipmentCancelled;

/**
 * Evento de dominio: el envío fue anulado antes de completarse (ADR 020). El motivo es opcional.
 */
it('expone el id del envío y el motivo', function (): void {
    $event = new ShipmentCancelled('ship-1', 'order_cancelled');

    expect($event->aggregateId())->toBe('ship-1')
        ->and($event->reason)->toBe('order_cancelled');
});

it('el motivo es opcional y por defecto nulo', function (): void {
    $event = new ShipmentCancelled('ship-1');

    expect($event->reason)->toBeNull();
});

it('nombra el evento y arma el payload con el id del agregado', function (): void {
    $event = new ShipmentCancelled('ship-1', 'order_cancelled');

    expect($event->eventName())->toBe('shipments.shipment_cancelled')
        ->and($event->payload())->toBe([
            'shipment_id' => 'ship-1',
            'reason' => 'order_cancelled',
        ]);
});

it('el payload lleva el motivo nulo cuando no se informa', function (): void {
    $event = new ShipmentCancelled('ship-1');

    expect($event->payload())->toBe([
        'shipment_id' => 'ship-1',
        'reason' => null,
    ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new ShipmentCancelled('ship-1');

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
