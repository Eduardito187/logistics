<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\Scene\SceneTiler;

/**
 * El teselador espacial (DX-001) divide el piso en celdas de lado fijo y asigna cada bin a su chunk; PHP puro.
 */
it('sanea el tamaño de celda por debajo del mínimo', function (): void {
    expect(SceneTiler::withCellSize(0.0)->cellSize())->toBe(SceneTiler::DEFAULT_CELL_SIZE_M)
        ->and(SceneTiler::withCellSize(-5.0)->cellSize())->toBe(SceneTiler::DEFAULT_CELL_SIZE_M)
        ->and(SceneTiler::withCellSize(5.0)->cellSize())->toBe(5.0);
});

it('usa (0,0) como origen cuando hay envolvente', function (): void {
    $tiler = SceneTiler::withCellSize(10.0);

    expect($tiler->origin(30.0, 20.0, [['x' => 5.0, 'y' => 5.0]]))->toBe(['x' => 0.0, 'y' => 0.0]);
});

it('usa la esquina mínima de los puntos cuando no hay envolvente', function (): void {
    $tiler = SceneTiler::withCellSize(10.0);

    expect($tiler->origin(null, null, [['x' => 12.0, 'y' => 7.0], ['x' => 4.0, 'y' => 9.0]]))
        ->toBe(['x' => 4.0, 'y' => 7.0]);
});

it('asigna el chunk por división entera relativa al origen', function (): void {
    $tiler = SceneTiler::withCellSize(10.0);

    expect($tiler->chunkFor(5.0, 2.0, 0.0, 0.0))->toBe(['col' => 0, 'row' => 0])
        ->and($tiler->chunkFor(25.0, 2.0, 0.0, 0.0))->toBe(['col' => 2, 'row' => 0])
        ->and($tiler->chunkFor(19.9, 10.0, 0.0, 0.0))->toBe(['col' => 1, 'row' => 1]);
});

it('calcula columnas y filas con al menos 1 de cada una', function (): void {
    $tiler = SceneTiler::withCellSize(10.0);

    expect($tiler->dimensions(30.0, 20.0))->toBe(['cols' => 3, 'rows' => 2])
        ->and($tiler->dimensions(0.0, 0.0))->toBe(['cols' => 1, 'rows' => 1])
        ->and($tiler->dimensions(25.0, 5.0))->toBe(['cols' => 3, 'rows' => 1]);
});
