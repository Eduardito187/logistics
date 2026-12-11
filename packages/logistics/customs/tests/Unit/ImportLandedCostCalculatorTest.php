<?php

declare(strict_types=1);

use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\ImportCharges;
use Logistics\Customs\Domain\ValueObject\TaxRate;

function calc(): ImportLandedCostCalculator
{
    return new ImportLandedCostCalculator;
}

it('prorratea flete por valor CIF y liquida GA/IVA sobre la base CIF+GA+ICE (IVA no capitalizado)', function (): void {
    $lines = [
        BondedLine::of('SKU-A', 2, 10000), // FOB 20000
        BondedLine::of('SKU-B', 1, 10000), // FOB 10000
    ];
    $charges = ImportCharges::of(freightCents: 3000);
    $rate = TaxRate::of(0.10, 0.0, 0.1494);

    $costing = calc()->calculate($lines, $charges, $rate);

    $a = $costing->forSku('SKU-A');
    $b = $costing->forSku('SKU-B');

    // Flete prorrateado por FOB: 3000 × 20000/30000 = 2000 ; 3000 × 10000/30000 = 1000.
    expect($a->freightCents)->toBe(2000)
        ->and($b->freightCents)->toBe(1000)
        // CIF = FOB + flete.
        ->and($a->cifCents)->toBe(22000)
        ->and($b->cifCents)->toBe(11000)
        // GA = 10% del CIF.
        ->and($a->gaCents)->toBe(2200)
        ->and($b->gaCents)->toBe(1100)
        // IVA sobre CIF+GA (ICE 0): A round(24200×0.1494)=3615 ; B round(12100×0.1494)=1808.
        ->and($a->ivaCents)->toBe(3615)
        ->and($b->ivaCents)->toBe(1808)
        // IVA NO capitalizado por defecto: landed = CIF + GA (+ICE 0).
        ->and($a->landedTotalCents)->toBe(24200)
        ->and($b->landedTotalCents)->toBe(12100)
        ->and($a->landedUnitCents)->toBe(12100)
        ->and($b->landedUnitCents)->toBe(12100);

    // La suma de los fletes prorrateados es EXACTAMENTE el total (sin perder centavos).
    expect($a->freightCents + $b->freightCents)->toBe(3000);
});

it('reparte el centavo sobrante del prorrateo a la línea de MAYOR valor (mayor resto)', function (): void {
    $lines = [
        BondedLine::of('SKU-A', 2, 10000), // FOB 20000 (mayor)
        BondedLine::of('SKU-B', 1, 10000), // FOB 10000
    ];
    // Flete 1000: A=666.67, B=333.33 → floors 666/333 (=999), el centavo sobrante va a A (mayor).
    $costing = calc()->calculate($lines, ImportCharges::of(freightCents: 1000), TaxRate::of(0.0, 0.0, 0.0));

    expect($costing->forSku('SKU-A')->freightCents)->toBe(667)
        ->and($costing->forSku('SKU-B')->freightCents)->toBe(333);
});

it('capitaliza el IVA al costo cuando la config lo pide', function (): void {
    $lines = [BondedLine::of('SKU-A', 1, 10000)];
    $rate = TaxRate::of(0.0, 0.0, 0.1494);

    $noCap = calc()->calculate($lines, ImportCharges::zero(), $rate, capitalizeIva: false);
    $cap = calc()->calculate($lines, ImportCharges::zero(), $rate, capitalizeIva: true);

    // IVA = round(10000×0.1494)=1494. Sin capitalizar: landed = CIF = 10000; capitalizando: 11494.
    expect($noCap->forSku('SKU-A')->ivaCents)->toBe(1494)
        ->and($noCap->forSku('SKU-A')->landedUnitCents)->toBe(10000)
        ->and($cap->forSku('SKU-A')->landedUnitCents)->toBe(11494);
});

it('sin gastos ni tasas, el costo nacionalizado unitario es el costo crudo (retrocompatible)', function (): void {
    $lines = [BondedLine::of('SKU-A', 7, 123450)];

    $costing = calc()->calculate($lines, ImportCharges::zero(), TaxRate::of(0.0, 0.0, 0.0));

    expect($costing->forSku('SKU-A')->landedUnitCents)->toBe(123450)
        ->and($costing->forSku('SKU-A')->cifCents)->toBe(864150);
});

it('prorratea por peso cuando se configura esa base y hay pesos declarados', function (): void {
    $lines = [
        BondedLine::of('SKU-A', 1, 10000, 3000), // peso 3000 g
        BondedLine::of('SKU-B', 1, 10000, 1000), // peso 1000 g
    ];
    // Flete 4000 por peso: A=3000, B=1000 (por valor serían 2000/2000).
    $costing = calc()->calculate(
        $lines,
        ImportCharges::of(freightCents: 4000),
        TaxRate::of(0.0, 0.0, 0.0),
        allocationBasis: ImportLandedCostCalculator::BASIS_WEIGHT,
    );

    expect($costing->forSku('SKU-A')->freightCents)->toBe(3000)
        ->and($costing->forSku('SKU-B')->freightCents)->toBe(1000);
});
