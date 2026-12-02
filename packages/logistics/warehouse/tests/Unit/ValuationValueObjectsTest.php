<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;

it('Money multiplica por factor en puntos básicos con aritmética entera (sin float)', function (): void {
    // 200.00 (20000 centavos) × 0.5 (5000 bp) = 100.00 (10000 centavos).
    $base = Money::of(20000, 'BOB');

    expect($base->multiplyByBasisPoints(5000)->cents)->toBe(10000)
        ->and($base->multiplyByBasisPoints(10000)->cents)->toBe(20000)
        ->and($base->multiplyByBasisPoints(0)->cents)->toBe(0);
});

it('Money redondea hacia abajo y suma solo la misma moneda', function (): void {
    // 1.01 (101) × 0.33 (3300 bp) = 33.33 → intdiv(101*3300,10000) = 33.
    expect(Money::of(101)->multiplyByBasisPoints(3300)->cents)->toBe(33);

    expect(Money::of(100, 'BOB')->add(Money::of(50, 'BOB'))->cents)->toBe(150);
    expect(fn () => Money::of(100, 'BOB')->add(Money::of(50, 'USD')))->toThrow(WarehouseException::class);
});

it('Money rechaza montos negativos y monedas inválidas', function (): void {
    expect(fn () => Money::of(-1))->toThrow(WarehouseException::class);
    expect(fn () => Money::of(100, 'BOLIVIANO'))->toThrow(WarehouseException::class);
});

it('ValuationFactor se acota a [0, 10000] y expone su ratio legible', function (): void {
    expect(ValuationFactor::ofBasisPoints(5000)->asRatio())->toBe('0.50')
        ->and(ValuationFactor::ofBasisPoints(8000)->asRatio())->toBe('0.80');

    expect(fn () => ValuationFactor::ofBasisPoints(-1))->toThrow(WarehouseException::class);
    expect(fn () => ValuationFactor::ofBasisPoints(10001))->toThrow(WarehouseException::class);
});

it('AssetValuation deriva el valor ajustado = base × factor (teléfono reparado 0.5)', function (): void {
    $valuation = AssetValuation::of('repaired', ValuationFactor::ofBasisPoints(5000), Money::of(20000, 'BOB'));

    expect($valuation->conditionCode)->toBe('repaired')
        ->and($valuation->baseValue->cents)->toBe(20000)
        ->and($valuation->adjustedValue->cents)->toBe(10000)
        ->and($valuation->adjustedValue->currency)->toBe('BOB');
});

it('AssetValuation rechaza condición vacía', function (): void {
    expect(fn () => AssetValuation::of('  ', ValuationFactor::ofBasisPoints(5000), Money::of(100)))
        ->toThrow(WarehouseException::class);
});
