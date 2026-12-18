<?php

declare(strict_types=1);

use Logistics\Planning\Domain\ValueObject\AutoPlanComposition;
use Logistics\Planning\Domain\ValueObject\DeliveryCandidate;
use Logistics\Planning\Domain\ValueObject\TruckLoad;

/*
| VO con la salida completa del motor de empaque de un día: los camiones armados y los pedidos sin asignar.
| Se prueban sus agregaciones: camiones planificados, total de paradas (suma de stopCount de cada camión)
| y cantidad de no asignados.
*/

function planCandidate(string $shipmentId): DeliveryCandidate
{
    return DeliveryCandidate::of($shipmentId, -16.5, -68.15, 10.0, 0.5, 'dep-1');
}

it('una composición vacía reporta cero en todo', function (): void {
    $composition = new AutoPlanComposition([], []);

    expect($composition->trucksPlanned())->toBe(0)
        ->and($composition->stopsPlanned())->toBe(0)
        ->and($composition->unassignedCount())->toBe(0);
});

it('cuenta camiones, suma las paradas de cada camión y cuenta los no asignados', function (): void {
    $truckA = new TruckLoad('vehicle-1', 'dep-1', [planCandidate('s-1'), planCandidate('s-2')], 20.0, 1.0);
    $truckB = new TruckLoad('vehicle-2', 'dep-1', [planCandidate('s-3')], 10.0, 0.5);

    $composition = new AutoPlanComposition([$truckA, $truckB], [planCandidate('s-4'), planCandidate('s-5')]);

    expect($composition->trucksPlanned())->toBe(2)
        ->and($composition->stopsPlanned())->toBe(3)
        ->and($composition->unassignedCount())->toBe(2);
});

it('expone los camiones y los no asignados que recibió', function (): void {
    $truck = new TruckLoad('vehicle-1', 'dep-1', [planCandidate('s-1')], 10.0, 0.5);
    $unassigned = [planCandidate('s-9')];

    $composition = new AutoPlanComposition([$truck], $unassigned);

    expect($composition->trucks)->toBe([$truck])
        ->and($composition->unassigned)->toBe($unassigned);
});
