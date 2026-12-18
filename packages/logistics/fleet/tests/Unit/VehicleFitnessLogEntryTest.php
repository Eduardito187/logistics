<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\ValueObject\VehicleFitnessLogEntry;

/**
 * Asiento de la bitácora de aptitud: contenedor inmutable de qué pasó, por qué, qué ítems y quién.
 */
it('construye el asiento con todos sus campos', function (): void {
    $entry = new VehicleFitnessLogEntry(
        'veh-1',
        'marked_unfit',
        'Frenos',
        ['brakes', 'engine'],
        'insp-1',
        'actor-1',
        'Admin',
    );

    expect($entry->vehicleId)->toBe('veh-1')
        ->and($entry->action)->toBe('marked_unfit')
        ->and($entry->reason)->toBe('Frenos')
        ->and($entry->failedItems)->toBe(['brakes', 'engine'])
        ->and($entry->inspectionId)->toBe('insp-1')
        ->and($entry->actorId)->toBe('actor-1')
        ->and($entry->actorLabel)->toBe('Admin');
});

it('acepta nulos en los campos opcionales (habilitación sin inspección ni actor)', function (): void {
    $entry = new VehicleFitnessLogEntry('veh-2', 'cleared', null, [], null, null, null);

    expect($entry->vehicleId)->toBe('veh-2')
        ->and($entry->action)->toBe('cleared')
        ->and($entry->reason)->toBeNull()
        ->and($entry->failedItems)->toBe([])
        ->and($entry->inspectionId)->toBeNull()
        ->and($entry->actorId)->toBeNull()
        ->and($entry->actorLabel)->toBeNull();
});
