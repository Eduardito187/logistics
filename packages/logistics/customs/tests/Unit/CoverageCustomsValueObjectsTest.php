<?php

declare(strict_types=1);

use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\CustomsValuation;
use Logistics\Customs\Domain\ValueObject\NationalizedCosting;
use Logistics\Customs\Domain\ValueObject\NationalizedLineCost;
use Logistics\Customs\Presentation\Filament\Support\ImportCostEstimate;

/**
 * Cobertura de los value objects de costeo/valoración y del ayudante de estimación del tablero que quedaban
 * a 0% (los otros tests ejercitan el calculador pero no estas ramas): totales de {@see NationalizedCosting},
 * forma primitiva de {@see NationalizedLineCost}, la valoración en aduana {@see CustomsValuation} con sus
 * caminos de error, y los cálculos puros de {@see ImportCostEstimate}. Todo PHP puro (sin Laravel).
 */

// --- NationalizedLineCost + NationalizedCosting ----------------------------------------------

/**
 * Arma un costo de línea nacionalizado con cifras conocidas (centavos enteros).
 */
function cuscovLineCost(string $sku, int $cif, int $ga, int $ice, int $iva, int $landedTotal): NationalizedLineCost
{
    return new NationalizedLineCost(
        sku: $sku,
        quantity: 2,
        fobCents: 20000,
        freightCents: 2000,
        insuranceCents: 500,
        cifCents: $cif,
        gaCents: $ga,
        iceCents: $ice,
        ivaCents: $iva,
        clearanceCents: 300,
        storageCents: 200,
        landedTotalCents: $landedTotal,
        landedUnitCents: (int) round($landedTotal / 2),
    );
}

it('expone la forma primitiva de un costo de línea nacionalizado con sus claves de contrato', function (): void {
    $array = cuscovLineCost('DIS-TV-55', 22500, 2250, 100, 3000, 25550)->toArray();

    expect($array)->toBe([
        'sku' => 'DIS-TV-55',
        'quantity' => 2,
        'fob_cents' => 20000,
        'freight_cents' => 2000,
        'insurance_cents' => 500,
        'cif_cents' => 22500,
        'ga_cents' => 2250,
        'ice_cents' => 100,
        'iva_cents' => 3000,
        'clearance_cents' => 300,
        'storage_cents' => 200,
        'landed_total_cents' => 25550,
        'landed_unit_cost_cents' => 12775,
    ]);
});

it('suma los totales de cabecera del costeo nacionalizado por sus líneas', function (): void {
    $costing = NationalizedCosting::fromLines([
        cuscovLineCost('DIS-A', 22500, 2250, 100, 3000, 25550),
        cuscovLineCost('DIS-B', 11250, 1125, 50, 1500, 12675),
    ]);

    expect($costing->lines())->toHaveCount(2)
        ->and($costing->totalCifCents())->toBe(33750)
        ->and($costing->totalLandedCents())->toBe(38225)
        // Tributos = Σ(GA + ICE + IVA): (2250+100+3000) + (1125+50+1500).
        ->and($costing->totalTaxesCents())->toBe(8025)
        ->and($costing->forSku('DIS-A')->cifCents)->toBe(22500);
});

it('lanza al pedir el costeo de un SKU que no está en la importación', function (): void {
    $costing = NationalizedCosting::fromLines([cuscovLineCost('DIS-A', 22500, 2250, 100, 3000, 25550)]);

    expect(fn () => $costing->forSku('DIS-NO-EXISTE'))->toThrow(CustomsException::class);
});

// --- CustomsValuation -------------------------------------------------------------------------

it('arma la valoración en aduana derivando el CIF de sus componentes y normaliza la moneda', function (): void {
    $valuation = CustomsValuation::of('bob', fobCents: 20000, freightCents: 3000, insuranceCents: 500);

    expect($valuation->toArray())->toBe([
        'currency' => 'BOB',
        'fob_cents' => 20000,
        'freight_cents' => 3000,
        'insurance_cents' => 500,
        // CIF derivado = FOB + flete + seguro.
        'cif_cents' => 23500,
    ]);
});

it('rechaza una moneda que no es un código ISO-3', function (): void {
    expect(fn () => CustomsValuation::of('US', 1, 0, 0))->toThrow(CustomsException::class);
});

it('rechaza un componente negativo de la valoración', function (): void {
    expect(fn () => CustomsValuation::of('BOB', 1000, -5, 0))->toThrow(CustomsException::class);
});

// --- ImportCostEstimate (ayudante de tablero, PHP puro) ---------------------------------------

it('calcula el FOB de la vista como Σ(cantidad × costo unitario) por línea', function (): void {
    $lines = [
        ['sku' => 'DIS-A', 'quantity' => 2, 'unit_cost_cents' => 10000],
        ['sku' => 'DIS-B', 'quantity' => 3, 'unit_cost_cents' => 5000],
        'basura-no-array',
    ];

    expect(ImportCostEstimate::fobCents($lines))->toBe(35000);
});

it('devuelve FOB 0 cuando las líneas no son un arreglo', function (): void {
    expect(ImportCostEstimate::fobCents('no-es-arreglo'))->toBe(0);
});

it('suma los gastos de cabecera ignorando valores negativos', function (): void {
    expect(ImportCostEstimate::chargesCents(1000, 500, -5, 200))->toBe(1700);
});

it('compone el landed cost estimado (FOB + gastos de cabecera)', function (): void {
    $lines = [['quantity' => 1, 'unit_cost_cents' => 10000]];

    expect(ImportCostEstimate::landedCents($lines, 1000, 500, 300, 200))->toBe(12000);
});

it('formatea centavos como importe con 2 decimales y la moneda', function (): void {
    expect(ImportCostEstimate::money(123456, 'BOB'))->toBe('1,234.56 BOB');
});
