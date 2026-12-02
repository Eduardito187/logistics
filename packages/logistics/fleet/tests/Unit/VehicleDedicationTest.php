<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\Event\VehicleDedicated;
use Logistics\Fleet\Domain\Event\VehicleDedicationCleared;
use Logistics\Fleet\Domain\Exception\FleetException;
use Logistics\Fleet\Domain\Model\Vehicle;
use Logistics\Fleet\Domain\ValueObject\Capacity;
use Logistics\Fleet\Domain\ValueObject\PlateNumber;
use Logistics\Fleet\Domain\ValueObject\VehicleId;

/**
 * Dedicación de un camión a un cliente corporativo (OLA 1.2, D6) en el agregado Vehicle: marcarla, grabar
 * el evento, ser idempotente y levantarla.
 */
function vehiculoParaDedicar(): Vehicle
{
    return Vehicle::register(
        VehicleId::generate(),
        PlateNumber::of('DED-001'),
        Capacity::of(3500, 18.0),
        'node-cd-lp',
    );
}

it('dedica el vehículo a un cliente y graba el evento', function (): void {
    $vehicle = vehiculoParaDedicar();
    $vehicle->releaseEvents();

    $vehicle->dedicateToCustomer('cust-A', 'ACME Corp');

    expect($vehicle->isDedicated())->toBeTrue()
        ->and($vehicle->dedicatedCustomerId())->toBe('cust-A')
        ->and($vehicle->dedicatedCustomerName())->toBe('ACME Corp');

    $events = $vehicle->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(VehicleDedicated::class)
        ->and($events[0]->eventName())->toBe('fleet.vehicle_dedicated')
        ->and($events[0]->customerId)->toBe('cust-A');
});

it('es idempotente: dedicar al mismo cliente no vuelve a grabar evento', function (): void {
    $vehicle = vehiculoParaDedicar();
    $vehicle->dedicateToCustomer('cust-A', 'ACME Corp');
    $vehicle->releaseEvents();

    $vehicle->dedicateToCustomer('cust-A', 'ACME Corp');

    expect($vehicle->releaseEvents())->toHaveCount(0);
});

it('rechaza una dedicación sin cliente', function (): void {
    vehiculoParaDedicar()->dedicateToCustomer('  ', 'ACME Corp');
})->throws(FleetException::class);

it('levanta la dedicación y graba el evento', function (): void {
    $vehicle = vehiculoParaDedicar();
    $vehicle->dedicateToCustomer('cust-A', 'ACME Corp');
    $vehicle->releaseEvents();

    $vehicle->clearDedication();

    expect($vehicle->isDedicated())->toBeFalse()
        ->and($vehicle->dedicatedCustomerId())->toBeNull();

    $events = $vehicle->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(VehicleDedicationCleared::class)
        ->and($events[0]->previousCustomerId)->toBe('cust-A');
});

it('es idempotente: levantar una dedicación inexistente no graba evento', function (): void {
    $vehicle = vehiculoParaDedicar();
    $vehicle->releaseEvents();

    $vehicle->clearDedication();

    expect($vehicle->releaseEvents())->toHaveCount(0);
});
