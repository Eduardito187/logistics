<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\Event\CrewVehicleChanged;
use Logistics\Shared\Domain\ValueObject\Uuid;

// Día para el que se arma la nueva tripulación tras el cambio de camión.
const CREW_VEHICLE_CHANGED_DATE = '2026-11-12';

/**
 * Evento de dominio: a un chofer le cambiaron el camión del día; la nueva tripulación reemplaza a la vieja.
 */
it('expone la tripulación anterior, el cambio de camión y la nueva asignación', function (): void {
    $shift = ['starts_at' => '08:00', 'ends_at' => '17:00'];
    $event = new CrewVehicleChanged(
        'crew-new',
        'crew-old',
        'driver-1',
        'veh-old',
        'veh-new',
        ['helper-1', 'helper-2'],
        CREW_VEHICLE_CHANGED_DATE,
        $shift,
    );

    expect($event->aggregateId())->toBe('crew-new')
        ->and($event->previousCrewId)->toBe('crew-old')
        ->and($event->driverId)->toBe('driver-1')
        ->and($event->previousVehicleId)->toBe('veh-old')
        ->and($event->vehicleId)->toBe('veh-new')
        ->and($event->helperIds)->toBe(['helper-1', 'helper-2'])
        ->and($event->assembledFor)->toBe(CREW_VEHICLE_CHANGED_DATE)
        ->and($event->shift)->toBe($shift);
});

it('el turno es opcional y por defecto nulo', function (): void {
    $event = new CrewVehicleChanged('crew-new', 'crew-old', 'driver-1', 'veh-old', 'veh-new', [], CREW_VEHICLE_CHANGED_DATE);

    expect($event->shift)->toBeNull()
        ->and($event->helperIds)->toBe([]);
});

it('nombra el evento y arma el payload', function (): void {
    $shift = ['starts_at' => '08:00', 'ends_at' => '17:00'];
    $event = new CrewVehicleChanged(
        'crew-new',
        'crew-old',
        'driver-1',
        'veh-old',
        'veh-new',
        ['helper-1'],
        CREW_VEHICLE_CHANGED_DATE,
        $shift,
    );

    expect($event->eventName())->toBe('fleet.crew_vehicle_changed')
        ->and($event->payload())->toBe([
            'previous_crew_id' => 'crew-old',
            'driver_id' => 'driver-1',
            'previous_vehicle_id' => 'veh-old',
            'vehicle_id' => 'veh-new',
            'helper_ids' => ['helper-1'],
            'assembled_for' => CREW_VEHICLE_CHANGED_DATE,
            'shift' => $shift,
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new CrewVehicleChanged('crew-new', 'crew-old', 'driver-1', 'veh-old', 'veh-new', [], CREW_VEHICLE_CHANGED_DATE);

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
