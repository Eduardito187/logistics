<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\ValueObject\VehicleFitness;

// Instante (ya normalizado al inicio del día) usado en los casos de no aptitud.
const VEHICLE_FITNESS_AT = '2026-11-12T00:00:00+00:00';

/**
 * Value object de aptitud del vehículo probado en forma directa (sin pasar por el agregado Vehicle):
 * un vehículo apto, uno no apto desde una fecha, y el corte por día del bloqueo.
 */
it('fit() crea un vehículo apto sin motivo ni ítems fallidos', function (): void {
    $fitness = VehicleFitness::fit();

    expect($fitness->isUnfit())->toBeFalse()
        ->and($fitness->unfitSince)->toBeNull()
        ->and($fitness->reason)->toBeNull()
        ->and($fitness->inspectionId)->toBeNull()
        ->and($fitness->failedItems)->toBe([]);
});

it('un vehículo apto lo está en cualquier fecha', function (): void {
    $fitness = VehicleFitness::fit();

    expect($fitness->isFitOn(new DateTimeImmutable('2026-01-01T00:00:00+00:00')))->toBeTrue();
});

it('unfit() normaliza la fecha al inicio del día y guarda los datos', function (): void {
    $fitness = VehicleFitness::unfit(
        new DateTimeImmutable('2026-11-12T15:45:00+00:00'),
        'Frenos',
        'insp-1',
        ['brakes', 'engine'],
    );

    expect($fitness->isUnfit())->toBeTrue()
        ->and($fitness->unfitSince->format('H:i:s'))->toBe('00:00:00')
        ->and($fitness->unfitSince->format('Y-m-d'))->toBe('2026-11-12')
        ->and($fitness->reason)->toBe('Frenos')
        ->and($fitness->inspectionId)->toBe('insp-1')
        ->and($fitness->failedItems)->toBe(['brakes', 'engine']);
});

it('reindexa los ítems fallidos con array_values', function (): void {
    $fitness = VehicleFitness::unfit(
        new DateTimeImmutable(VEHICLE_FITNESS_AT),
        'Frenos',
        null,
        [5 => 'brakes', 9 => 'engine'],
    );

    expect($fitness->failedItems)->toBe(['brakes', 'engine'])
        ->and($fitness->inspectionId)->toBeNull();
});

it('no apto desde unfitSince (inclusive) en adelante; apto en los días previos', function (): void {
    $fitness = VehicleFitness::unfit(
        new DateTimeImmutable(VEHICLE_FITNESS_AT),
        'Frenos',
        'insp-1',
        ['brakes'],
    );

    expect($fitness->isFitOn(new DateTimeImmutable('2026-11-11T23:59:00+00:00')))->toBeTrue()
        ->and($fitness->isFitOn(new DateTimeImmutable(VEHICLE_FITNESS_AT)))->toBeFalse()
        ->and($fitness->isFitOn(new DateTimeImmutable('2026-11-20T00:00:00+00:00')))->toBeFalse();
});
