<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Service\TruckLoadPlanner;
use Logistics\Planning\Domain\ValueObject\LoadItem;
use Logistics\Planning\Domain\ValueObject\UnfitBox;

it('places a single box at the origin inside the cargo box', function (): void {
    $planner = new TruckLoadPlanner;

    // Cajón 100×100×100 cm; una caja 50×50×50 de 8 kg: entra una sola vez.
    $plan = $planner->plan(100.0, 100.0, 100.0, [
        LoadItem::of('SKU-A', 'Box A', 50.0, 50.0, 50.0, 8.0, 1),
    ]);

    expect($plan->placements)->toHaveCount(1)
        ->and($plan->fitsAll())->toBeTrue()
        ->and($plan->unplaced)->toBe([])
        ->and($plan->usedKg)->toBe(8.0)
        // Volumen: 50^3 cm³ = 125.000 cm³ = 0.125 m³.
        ->and($plan->usedM3)->toBe(0.125)
        // Ocupación geométrica = 125.000 / 1.000.000 = 0.125.
        ->and($plan->volumeUtilization)->toBe(0.125);

    $box = $plan->placements[0];
    expect($box->x)->toBe(0.0)
        ->and($box->y)->toBe(0.0)
        ->and($box->z)->toBe(0.0)
        ->and($box->loadOrder)->toBe(1)
        ->and($box->sku)->toBe('SKU-A');
});

it('keeps every placed box within the cargo box bounds', function (): void {
    $planner = new TruckLoadPlanner;

    // Ocho cajas 50×50×50 en un cajón 100×100×100: entran justas (2×2×2).
    $plan = $planner->plan(100.0, 100.0, 100.0, [
        LoadItem::of('SKU-A', 'Box A', 50.0, 50.0, 50.0, 1.0, 8),
    ]);

    expect($plan->placements)->toHaveCount(8)
        ->and($plan->fitsAll())->toBeTrue();

    foreach ($plan->placements as $box) {
        expect($box->x + $box->l)->toBeLessThanOrEqual(100.0 + 0.001)
            ->and($box->y + $box->w)->toBeLessThanOrEqual(100.0 + 0.001)
            ->and($box->z + $box->h)->toBeLessThanOrEqual(100.0 + 0.001);
    }

    // El orden de carga es 1..8 sin huecos.
    $orders = array_map(static fn ($b): int => $b->loadOrder, $plan->placements);
    sort($orders);
    expect($orders)->toBe(range(1, 8));
});

it('marks boxes that overflow the cargo box as not placed', function (): void {
    $planner = new TruckLoadPlanner;

    // Diez cajas 50×50×50 en un cajón 100×100×100: entran 8; sobran 2 (overflow).
    $plan = $planner->plan(100.0, 100.0, 100.0, [
        LoadItem::of('SKU-A', 'Box A', 50.0, 50.0, 50.0, 1.0, 10),
    ]);

    expect($plan->placements)->toHaveCount(8)
        ->and($plan->fitsAll())->toBeFalse()
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_OVERFLOW))->toBe(2)
        ->and($plan->unplacedUnits())->toBe(2);
});

it('marks a box taller than the cargo box as overflow', function (): void {
    $planner = new TruckLoadPlanner;

    // Caja de 300 cm de alto en un cajón de 100 cm de alto: imposible → overflow.
    $plan = $planner->plan(100.0, 100.0, 100.0, [
        LoadItem::of('SKU-T', 'Tall', 50.0, 50.0, 300.0, 1.0, 1),
    ]);

    expect($plan->placements)->toBe([])
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_OVERFLOW))->toBe(1);
});

it('rotates a box in-plane to fit when only the rotated footprint goes in', function (): void {
    $planner = new TruckLoadPlanner;

    // Cajón 120×60×50; caja 60×110×40: sin rotar no entra (ancho 110 > 60), rotada sí (110<120, 60<=60).
    $plan = $planner->plan(120.0, 60.0, 50.0, [
        LoadItem::of('SKU-R', 'Rot', 60.0, 110.0, 40.0, 1.0, 1),
    ]);

    expect($plan->placements)->toHaveCount(1)
        ->and($plan->placements[0]->rotated)->toBeTrue()
        // La huella colocada es (110 a lo largo, 60 a lo ancho).
        ->and($plan->placements[0]->l)->toBe(110.0)
        ->and($plan->placements[0]->w)->toBe(60.0);
});

it('counts weight and marks items without dimensions as not placed', function (): void {
    $planner = new TruckLoadPlanner;

    // Un ítem sin alto: cuenta su peso, pero no se puede ubicar (sin dimensiones).
    $plan = $planner->plan(100.0, 100.0, 100.0, [
        LoadItem::of('SKU-N', 'No dims', 50.0, 50.0, null, 12.0, 2),
    ]);

    expect($plan->placements)->toBe([])
        ->and($plan->usedKg)->toBe(24.0)
        ->and($plan->usedM3)->toBe(0.0)
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_NO_DIMENSIONS))->toBe(2);
});

it('returns an empty plan with all items unplaced when the cargo box has no dimensions', function (): void {
    $planner = new TruckLoadPlanner;

    $plan = $planner->plan(null, null, null, [
        LoadItem::of('SKU-A', 'Box A', 50.0, 50.0, 50.0, 5.0, 3),
    ]);

    expect($plan->placements)->toBe([])
        ->and($plan->volumeUtilization)->toBeNull()
        ->and($plan->usedKg)->toBe(15.0)
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_NO_DIMENSIONS))->toBe(3);
});

it('loads the heaviest box first', function (): void {
    $planner = new TruckLoadPlanner;

    $plan = $planner->plan(300.0, 100.0, 100.0, [
        LoadItem::of('LIGHT', 'Light', 50.0, 50.0, 50.0, 1.0, 1),
        LoadItem::of('HEAVY', 'Heavy', 50.0, 50.0, 50.0, 99.0, 1),
    ]);

    expect($plan->placements)->toHaveCount(2)
        ->and($plan->placements[0]->sku)->toBe('HEAVY')
        ->and($plan->placements[0]->loadOrder)->toBe(1);
});

it('loads the last delivery stop first so the first stop stays near the door (LIFO)', function (): void {
    $planner = new TruckLoadPlanner;

    // Cajón largo; dos cajas iguales de paradas 1 y 2. La parada 2 (se entrega después) se carga primero
    // (al fondo, x=0); la parada 1 (se entrega primero) queda cargada después, más cerca de la puerta.
    $plan = $planner->plan(300.0, 100.0, 100.0, [
        LoadItem::of('SKU-S1', 'Stop 1 box', 50.0, 50.0, 50.0, 10.0, 1, stopSequence: 1, destinationLabel: 'First'),
        LoadItem::of('SKU-S2', 'Stop 2 box', 50.0, 50.0, 50.0, 10.0, 1, stopSequence: 2, destinationLabel: 'Second'),
    ]);

    expect($plan->placements)->toHaveCount(2)
        ->and($plan->placements[0]->stopSequence)->toBe(2)
        ->and($plan->placements[0]->x)->toBe(0.0)
        ->and($plan->placements[0]->loadOrder)->toBe(1)
        ->and($plan->placements[1]->stopSequence)->toBe(1)
        ->and($plan->placements[1]->x)->toBeGreaterThan($plan->placements[0]->x);
});

it('refuses to stack a box on top of a fragile one', function (): void {
    $planner = new TruckLoadPlanner;

    // Cajón de planta 50×50 (una sola columna) y 200 de alto: la 2ª caja solo podría ir ENCIMA de la 1ª.
    // La 1ª es frágil (más pesada → se carga primero, abajo), así que la 2ª no se puede apilar → overflow.
    $plan = $planner->plan(50.0, 50.0, 200.0, [
        LoadItem::of('FRAGILE', 'Fragile', 50.0, 50.0, 50.0, 30.0, 1, fragile: true),
        LoadItem::of('NORMAL', 'Normal', 50.0, 50.0, 50.0, 5.0, 1),
    ]);

    expect($plan->placements)->toHaveCount(1)
        ->and($plan->placements[0]->sku)->toBe('FRAGILE')
        ->and($plan->placements[0]->fragile)->toBeTrue()
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_OVERFLOW))->toBe(1);
});

it('does not rotate a box flagged as non-rotatable', function (): void {
    $planner = new TruckLoadPlanner;

    // Misma caja del test de rotación, pero NO rotable: sin girar no entra (ancho 110 > 60) → overflow.
    $plan = $planner->plan(120.0, 60.0, 50.0, [
        LoadItem::of('SKU-NR', 'No rot', 60.0, 110.0, 40.0, 1.0, 1, rotatable: false),
    ]);

    expect($plan->placements)->toBe([])
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_OVERFLOW))->toBe(1);
});
