<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\Event\CrewDisbanded;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Evento de dominio: una tripulación quedó sin efecto porque otro chofer se quedó con el camión.
 */
it('expone los datos de la tripulación deshecha', function (): void {
    $event = new CrewDisbanded('crew-1', 'driver-1', 'veh-1', '2026-11-12', 'displaced');

    expect($event->aggregateId())->toBe('crew-1')
        ->and($event->driverId)->toBe('driver-1')
        ->and($event->vehicleId)->toBe('veh-1')
        ->and($event->assembledFor)->toBe('2026-11-12')
        ->and($event->reason)->toBe('displaced');
});

it('nombra el evento y arma el payload', function (): void {
    $event = new CrewDisbanded('crew-1', 'driver-1', 'veh-1', '2026-11-12', 'displaced');

    expect($event->eventName())->toBe('fleet.crew_disbanded')
        ->and($event->payload())->toBe([
            'driver_id' => 'driver-1',
            'vehicle_id' => 'veh-1',
            'assembled_for' => '2026-11-12',
            'reason' => 'displaced',
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new CrewDisbanded('crew-1', 'driver-1', 'veh-1', '2026-11-12', 'displaced');

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
