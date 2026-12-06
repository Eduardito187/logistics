<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;

it('construye una geometría válida y expone sus campos', function (): void {
    $geometry = BinGeometry::of(1.0, 2.0, 0.5, 0.8, 1.2, 0.6, 50.0, 0.4);

    expect($geometry->x)->toBe(1.0)
        ->and($geometry->y)->toBe(2.0)
        ->and($geometry->z)->toBe(0.5)
        ->and($geometry->w)->toBe(0.8)
        ->and($geometry->maxWeightKg)->toBe(50.0)
        ->and($geometry->maxVolumeM3)->toBe(0.4);
});

it('calcula el volumen geométrico del bin (w × d × h)', function (): void {
    expect(BinGeometry::of(0.0, 0.0, 0.0, 2.0, 3.0, 4.0)->containsVolumeM3())->toBe(24.0);
});

it('admite capacidad opcional ausente', function (): void {
    $geometry = BinGeometry::of(0.0, 0.0, 0.0, 1.0, 1.0, 1.0);

    expect($geometry->maxWeightKg)->toBeNull()
        ->and($geometry->maxVolumeM3)->toBeNull();
});

it('rechaza una posición negativa', function (): void {
    expect(fn () => BinGeometry::of(-1.0, 0.0, 0.0, 1.0, 1.0, 1.0))->toThrow(WarehouseException::class);
});

it('rechaza un tamaño no positivo', function (): void {
    expect(fn () => BinGeometry::of(0.0, 0.0, 0.0, 0.0, 1.0, 1.0))->toThrow(WarehouseException::class);
});

it('rechaza una capacidad no positiva', function (): void {
    expect(fn () => BinGeometry::of(0.0, 0.0, 0.0, 1.0, 1.0, 1.0, -5.0))->toThrow(WarehouseException::class);
});

it('equals compara todos los campos', function (): void {
    $a = BinGeometry::of(1.0, 1.0, 1.0, 1.0, 1.0, 1.0, 10.0, 0.5);
    $b = BinGeometry::of(1.0, 1.0, 1.0, 1.0, 1.0, 1.0, 10.0, 0.5);
    $c = BinGeometry::of(1.0, 1.0, 1.0, 1.0, 1.0, 2.0, 10.0, 0.5);

    expect($a->equals($b))->toBeTrue()
        ->and($a->equals($c))->toBeFalse();
});
