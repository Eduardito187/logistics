<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\Event\CrewDisbanded;
use Logistics\Shared\Domain\ValueObject\Uuid;

// Día para el que estaba armada la tripulación deshecha.
const CREW_DISBANDED_DATE = '2026-11-12';

/**
 * Evento de dominio: una tripulación quedó sin efecto porque otro chofer se quedó con el camión.
 */
it('expone los datos de la tripulación deshecha', function (): void {
    $event = new CrewDisbanded('crew-1', 'driver-1', 'veh-1', CREW_DISBANDED_DATE, 'displaced');

    expect($event->aggregateId())->toBe('crew-1')
        ->and($event->driverId)->toBe('driver-1')
        ->and($event->vehicleId)->toBe('veh-1')
        ->and($event->assembledFor)->toBe(CREW_DISBANDED_DATE)
        ->and($event->reason)->toBe('displaced');
});

it('nombra el evento y arma el payload', function (): void {
    $event = new CrewDisbanded('crew-1', 'driver-1', 'veh-1', CREW_DISBANDED_DATE, 'displaced');

    expect($event->eventName())->toBe('fleet.crew_disbanded')
        ->and($event->payload())->toBe([
            'driver_id' => 'driver-1',
            'vehicle_id' => 'veh-1',
            'assembled_for' => CREW_DISBANDED_DATE,
            'reason' => 'displaced',
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new CrewDisbanded('crew-1', 'driver-1', 'veh-1', CREW_DISBANDED_DATE, 'displaced');

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
