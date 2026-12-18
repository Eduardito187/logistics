<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Domain\Event\ShipmentAddressRescored;

/**
 * Evento de dominio: se recalculó la confianza de la dirección del envío (p. ej. tras geocodificar).
 */
it('expone el id del envío y la confianza recalculada', function (): void {
    $event = new ShipmentAddressRescored('ship-1', 82, 'high');

    expect($event->aggregateId())->toBe('ship-1')
        ->and($event->addressConfidenceScore)->toBe(82)
        ->and($event->addressConfidenceLevel)->toBe('high');
});

it('nombra el evento y arma el payload con el id del agregado', function (): void {
    $event = new ShipmentAddressRescored('ship-1', 82, 'high');

    expect($event->eventName())->toBe('shipments.shipment_address_rescored')
        ->and($event->payload())->toBe([
            'shipment_id' => 'ship-1',
            'address_confidence_score' => 82,
            'address_confidence_level' => 'high',
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new ShipmentAddressRescored('ship-1', 10, 'low');

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
