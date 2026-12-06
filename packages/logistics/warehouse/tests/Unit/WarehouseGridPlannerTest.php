<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Service\WarehouseGridPlanner;
use Logistics\Warehouse\Domain\ValueObject\BinCapacity;
use Logistics\Warehouse\Domain\ValueObject\GridArrangement;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;

const PLANNER_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

/**
 * Envolvente de prueba: por defecto amplia para que todos los bins quepan.
 */
function plannerEnvelope(float $width = 20.0, float $depth = 20.0, float $height = 6.0): NodeLayout
{
    return NodeLayout::of(PLANNER_NODE, $width, $depth, $height);
}

it('devuelve lista vacía si no hay bins por colocar', function (): void {
    $planner = new WarehouseGridPlanner;

    expect($planner->plan(plannerEnvelope(), [], GridArrangement::of(1.0, 1.0, 1.5)))->toBe([]);
});

it('coloca los bins en columnas dentro de una misma fila y nivel', function (): void {
    $planner = new WarehouseGridPlanner;
    // Nodo ancho, poco fondo y poco alto: una sola fila y un solo nivel, varias columnas.
    $envelope = plannerEnvelope(width: 20.0, depth: 3.0, height: 1.0);
    $arrangement = GridArrangement::of(binWidth: 1.0, binDepth: 1.0, binHeight: 1.0, gap: 1.0, aisle: 2.0, margin: 1.0);

    $placements = $planner->plan($envelope, ['a', 'b', 'c'], $arrangement);

    expect($placements)->toHaveCount(3)
        // Primera columna en el margen; cada siguiente a +(binWidth + gap) = +2.
        ->and($placements[0]->geometry->x)->toBe(1.0)
        ->and($placements[1]->geometry->x)->toBe(3.0)
        ->and($placements[2]->geometry->x)->toBe(5.0)
        // Misma fila y nivel: y y z constantes.
        ->and($placements[0]->geometry->y)->toBe(1.0)
        ->and($placements[2]->geometry->y)->toBe(1.0)
        ->and($placements[0]->geometry->z)->toBe(0.0)
        // La identidad se conserva en orden.
        ->and($placements[0]->locationId)->toBe('a')
        ->and($placements[2]->locationId)->toBe('c');
});

it('apila en niveles cuando se agotan columnas y filas', function (): void {
    $planner = new WarehouseGridPlanner;
    // Envolvente que admite exactamente 1 columna × 1 fila por nivel → el 2.º bin sube de nivel.
    $envelope = plannerEnvelope(width: 2.0, depth: 2.0, height: 4.0);
    $arrangement = GridArrangement::of(binWidth: 1.0, binDepth: 1.0, binHeight: 1.0, gap: 0.5, aisle: 5.0, margin: 0.5);

    $placements = $planner->plan($envelope, ['a', 'b'], $arrangement);

    expect($placements)->toHaveCount(2)
        ->and($placements[0]->geometry->z)->toBe(0.0)
        ->and($placements[1]->geometry->z)->toBe(1.0)
        // Misma columna/fila: x e y iguales entre niveles.
        ->and($placements[0]->geometry->x)->toBe($placements[1]->geometry->x)
        ->and($placements[0]->geometry->y)->toBe($placements[1]->geometry->y);
});

it('es determinista: mismas entradas producen las mismas posiciones', function (): void {
    $planner = new WarehouseGridPlanner;
    $arrangement = GridArrangement::of(1.0, 1.0, 1.5);
    $ids = ['x', 'y', 'z', 'w'];

    $first = $planner->plan(plannerEnvelope(), $ids, $arrangement);
    $second = $planner->plan(plannerEnvelope(), $ids, $arrangement);

    $flatten = static fn (array $ps): array => array_map(
        static fn ($p): array => [$p->locationId, $p->geometry->x, $p->geometry->y, $p->geometry->z],
        $ps,
    );

    expect($flatten($first))->toBe($flatten($second));
});

it('propaga la capacidad opcional del bin a cada geometría', function (): void {
    $planner = new WarehouseGridPlanner;
    $arrangement = GridArrangement::of(1.0, 1.0, 1.5, capacity: new BinCapacity(maxWeightKg: 80.0, maxVolumeM3: 1.2));

    $placements = $planner->plan(plannerEnvelope(), ['a'], $arrangement);

    expect($placements[0]->geometry->maxWeightKg)->toBe(80.0)
        ->and($placements[0]->geometry->maxVolumeM3)->toBe(1.2);
});

it('rechaza cuando los bins no caben en la envolvente', function (): void {
    $planner = new WarehouseGridPlanner;
    // 1 columna × 1 fila × 1 nivel = capacidad 1, pero hay 2 bins.
    $envelope = plannerEnvelope(width: 2.0, depth: 2.0, height: 1.0);
    $arrangement = GridArrangement::of(binWidth: 1.0, binDepth: 1.0, binHeight: 1.0, gap: 0.5, aisle: 5.0, margin: 0.5);

    expect(fn () => $planner->plan($envelope, ['a', 'b'], $arrangement))
        ->toThrow(WarehouseException::class);
});

it('rechaza cuando un bin es más grande que la envolvente', function (): void {
    $planner = new WarehouseGridPlanner;
    $envelope = plannerEnvelope(width: 1.0, depth: 10.0, height: 10.0);

    expect(fn () => $planner->plan($envelope, ['a'], GridArrangement::of(5.0, 1.0, 1.0)))
        ->toThrow(WarehouseException::class);
});
