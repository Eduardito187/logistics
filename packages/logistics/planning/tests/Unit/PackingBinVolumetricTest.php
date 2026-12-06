<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Service\DailyPlanComposer;
use Logistics\Planning\Domain\Service\PackingBin;
use Logistics\Planning\Domain\Service\VehicleCompatibility;
use Logistics\Planning\Domain\ValueObject\AutoPlanParameters;
use Logistics\Planning\Domain\ValueObject\DeliveryCandidate;
use Logistics\Planning\Domain\ValueObject\PackResult;
use Logistics\Planning\Domain\ValueObject\PlanStrategy;
use Logistics\Planning\Domain\ValueObject\VehicleCapacitySpec;
use Logistics\Planning\Domain\ValueObject\VehicleRouteProfile;

/**
 * Parámetros sin holgura (100 % de la capacidad nominal) para que las cuentas de capacidad sean exactas.
 */
function volumetricParams(): AutoPlanParameters
{
    return new AutoPlanParameters(PlanStrategy::Optimization, '2026-10-13T07:30:00+00:00', 10.0, 0.05, 0.0);
}

it('packs candidates WITHOUT dimensions exactly as before, reporting the heuristic method (no regression)', function (): void {
    $composer = new DailyPlanComposer;
    // Mismo caso histórico: un camión de 20 kg, tres pedidos de 8 kg SIN dimensiones → entran dos.
    $vehicles = [VehicleCapacitySpec::of('veh-1', 20.0, 100.0, 'node-base', true)];
    $candidates = [
        DeliveryCandidate::of('shp-a', -16.5, -68.15, 8.0, 0.1, 'LP', 'z1'),
        DeliveryCandidate::of('shp-b', -16.5, -68.15, 8.0, 0.1, 'LP', 'z1'),
        DeliveryCandidate::of('shp-c', -16.5, -68.15, 8.0, 0.1, 'LP', 'z1'),
    ];

    $composition = $composer->compose($candidates, $vehicles, volumetricParams());

    expect($composition->trucksPlanned())->toBe(1)
        ->and($composition->stopsPlanned())->toBe(2)
        ->and($composition->unassignedCount())->toBe(1)
        ->and($composition->trucks[0]->usedKg)->toBe(16.0)
        // Sin dimensiones, el empaque es por heurística kg/m3 (comportamiento idéntico al de siempre).
        ->and($composition->trucks[0]->packingMethod)->toBe(PackResult::METHOD_HEURISTIC);
});

it('rejects a candidate that passes kg/m3 but does not fit the cargo box geometrically', function (): void {
    $composer = new DailyPlanComposer;
    // Cajón 100×100×100 cm, capacidad holgada en kg/m3; pieza 150×10×10 (muy larga): pasa kg/m3, no cabe.
    $vehicles = [VehicleCapacitySpec::of(
        'veh-1',
        1000.0,
        1000.0,
        'node-base',
        true,
        cargoLengthCm: 100.0,
        cargoWidthCm: 100.0,
        cargoHeightCm: 100.0,
    )];
    $candidates = [DeliveryCandidate::of(
        'shp-long',
        -16.5,
        -68.15,
        5.0,
        0.015,
        'LP',
        'z1',
        lengthCm: 150.0,
        widthCm: 10.0,
        heightCm: 10.0,
    )];

    $composition = $composer->compose($candidates, $vehicles, volumetricParams());

    expect($composition->trucksPlanned())->toBe(0)
        ->and($composition->unassignedCount())->toBe(1);
});

it('accepts a candidate that fits geometrically and reports the volumetric method', function (): void {
    $composer = new DailyPlanComposer;
    $vehicles = [VehicleCapacitySpec::of(
        'veh-1',
        1000.0,
        1000.0,
        'node-base',
        true,
        cargoLengthCm: 100.0,
        cargoWidthCm: 100.0,
        cargoHeightCm: 100.0,
    )];
    $candidates = [DeliveryCandidate::of(
        'shp-ok',
        -16.5,
        -68.15,
        5.0,
        0.125,
        'LP',
        'z1',
        lengthCm: 50.0,
        widthCm: 50.0,
        heightCm: 50.0,
    )];

    $composition = $composer->compose($candidates, $vehicles, volumetricParams());

    expect($composition->trucksPlanned())->toBe(1)
        ->and($composition->unassignedCount())->toBe(0)
        ->and($composition->trucks[0]->packingMethod)->toBe(PackResult::METHOD_VOLUMETRIC);
});

it('a bin without dimensions accepts by the kg/m3 heuristic and reports heuristic method', function (): void {
    // Bin directo sin dimensiones de cajón: acepta mientras quepa por kg/m3 (comportamiento de siempre).
    $bin = new PackingBin('veh-1', null, 20.0, 10.0, VehicleRouteProfile::unrestricted(), new VehicleCompatibility);
    $candidate = DeliveryCandidate::of('shp-a', -16.5, -68.15, 8.0, 0.1, 'LP', 'z1');

    expect($bin->accepts($candidate, null))->toBeTrue();
    $bin->place($candidate, null);

    expect($bin->method())->toBe(PackResult::METHOD_HEURISTIC)
        ->and($bin->usedKg())->toBe(8.0);
});
