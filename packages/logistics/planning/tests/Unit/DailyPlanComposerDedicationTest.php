<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Service\DailyPlanComposer;
use Logistics\Planning\Domain\ValueObject\AutoPlanParameters;
use Logistics\Planning\Domain\ValueObject\DeliveryCandidate;
use Logistics\Planning\Domain\ValueObject\PlanStrategy;
use Logistics\Planning\Domain\ValueObject\VehicleCapacitySpec;

/**
 * Restricción DURA de dedicación (OLA 1.2, D6): un camión DEDICADO a un cliente corporativo solo acepta
 * envíos de ESE cliente; el planificador no le mezcla pedidos de otros clientes (ni los sin cliente). Un
 * camión SIN dedicación acepta cualquier envío, igual que antes (fail-open).
 *
 * Helpers con prefijo del package para no chocar con los de otros archivos de test (Pest carga todos en un
 * mismo proceso).
 */
function dedicationParams(): AutoPlanParameters
{
    return new AutoPlanParameters(PlanStrategy::Optimization, '2026-10-13T07:30:00+00:00', 10.0, 0.05, 0.0);
}

function dedicatedVehicle(string $id, ?string $customerId): VehicleCapacitySpec
{
    return VehicleCapacitySpec::of(
        vehicleId: $id,
        capacityKg: 10000.0,
        capacityM3: 10000.0,
        homeBaseNodeId: 'node-base',
        hasCrew: true,
        departmentId: 'LP',
        dedicatedCustomerId: $customerId,
    );
}

function customerCandidate(string $id, ?string $customerId): DeliveryCandidate
{
    return DeliveryCandidate::of(
        shipmentId: $id,
        latitude: -16.5,
        longitude: -68.15,
        weightKg: 5.0,
        volumeM3: 0.1,
        departmentId: 'LP',
        zoneKey: 'z1',
        customerId: $customerId,
    );
}

it('a dedicated vehicle accepts shipments of its own customer', function (): void {
    $composer = new DailyPlanComposer;
    $trucks = [dedicatedVehicle('veh-1', 'cust-A')];
    $candidates = [
        customerCandidate('shp-a1', 'cust-A'),
        customerCandidate('shp-a2', 'cust-A'),
    ];

    $composition = $composer->compose($candidates, $trucks, dedicationParams());

    expect($composition->stopsPlanned())->toBe(2)
        ->and($composition->unassignedCount())->toBe(0);
});

it('a dedicated vehicle rejects shipments of another customer (hard rule D6)', function (): void {
    $composer = new DailyPlanComposer;
    $trucks = [dedicatedVehicle('veh-1', 'cust-A')];
    $candidates = [
        customerCandidate('shp-a1', 'cust-A'),
        customerCandidate('shp-b1', 'cust-B'),
    ];

    $composition = $composer->compose($candidates, $trucks, dedicationParams());

    // Solo el envío del cliente dedicado entra; el del otro cliente queda sin asignar.
    expect($composition->stopsPlanned())->toBe(1)
        ->and($composition->unassignedCount())->toBe(1)
        ->and($composition->unassigned[0]->shipmentId)->toBe('shp-b1');
});

it('a dedicated vehicle does not take shipments without a customer', function (): void {
    $composer = new DailyPlanComposer;
    $trucks = [dedicatedVehicle('veh-1', 'cust-A')];
    $candidates = [customerCandidate('shp-nobody', null)];

    $composition = $composer->compose($candidates, $trucks, dedicationParams());

    expect($composition->stopsPlanned())->toBe(0)
        ->and($composition->unassignedCount())->toBe(1);
});

it('a non-dedicated vehicle behaves as before and takes every customer', function (): void {
    $composer = new DailyPlanComposer;
    $trucks = [dedicatedVehicle('veh-1', null)];
    $candidates = [
        customerCandidate('shp-a1', 'cust-A'),
        customerCandidate('shp-b1', 'cust-B'),
        customerCandidate('shp-none', null),
    ];

    $composition = $composer->compose($candidates, $trucks, dedicationParams());

    // Sin dedicación, todo se asigna: compatibilidad con el comportamiento previo.
    expect($composition->stopsPlanned())->toBe(3)
        ->and($composition->unassignedCount())->toBe(0);
});
