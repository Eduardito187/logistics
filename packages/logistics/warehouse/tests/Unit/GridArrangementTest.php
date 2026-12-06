<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinCapacity;
use Logistics\Warehouse\Domain\ValueObject\GridArrangement;

it('construye parámetros de grilla válidos con sus defaults', function (): void {
    $arrangement = GridArrangement::of(1.0, 1.2, 1.5);

    expect($arrangement->binWidth)->toBe(1.0)
        ->and($arrangement->binDepth)->toBe(1.2)
        ->and($arrangement->binHeight)->toBe(1.5)
        ->and($arrangement->gap)->toBe(0.1)
        ->and($arrangement->aisle)->toBe(2.0)
        ->and($arrangement->margin)->toBe(1.0)
        ->and($arrangement->maxWeightKg)->toBeNull();
});

it('rechaza un tamaño de bin no positivo', function (): void {
    expect(fn () => GridArrangement::of(0.0, 1.0, 1.0))->toThrow(WarehouseException::class);
});

it('rechaza una separación o margen negativos', function (): void {
    expect(fn () => GridArrangement::of(1.0, 1.0, 1.0, gap: -0.1))->toThrow(WarehouseException::class);
    expect(fn () => GridArrangement::of(1.0, 1.0, 1.0, margin: -1.0))->toThrow(WarehouseException::class);
});

it('rechaza una capacidad opcional no positiva', function (): void {
    expect(fn () => GridArrangement::of(1.0, 1.0, 1.0, capacity: new BinCapacity(maxWeightKg: 0.0)))->toThrow(WarehouseException::class);
});
