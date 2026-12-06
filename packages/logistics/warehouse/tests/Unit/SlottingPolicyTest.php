<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\SlottingPolicy;
use Logistics\Warehouse\Domain\ValueObject\BinCandidate;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;

/**
 * Candidato de prueba: por defecto vacío, con capacidad holgada y sin contener el SKU.
 */
function slottingCandidate(
    string $code,
    ?float $distance = null,
    ?float $remainingVolume = null,
    ?float $remainingWeight = null,
    bool $stocksSku = false,
): BinCandidate {
    return new BinCandidate('loc-'.$code, $code, 'path '.$code, $distance, $remainingWeight, $remainingVolume, $stocksSku);
}

it('para un SKU caliente prefiere el bin más cerca de la salida', function (): void {
    $policy = new SlottingPolicy;
    $ranked = $policy->rank(SkuProfile::of(SkuProfile::PRIORITY_HOT), 1, [
        slottingCandidate('FAR', distance: 100.0),
        slottingCandidate('NEAR', distance: 5.0),
    ]);

    expect($ranked)->toHaveCount(2)
        ->and($ranked[0]->code)->toBe('NEAR')
        ->and($ranked[0]->reason)->toContain('Closest to dispatch');
});

it('clase A de velocidad también prioriza la cercanía a la salida', function (): void {
    $policy = new SlottingPolicy;
    $ranked = $policy->rank(SkuProfile::of(SkuProfile::PRIORITY_NORMAL, 'A'), 1, [
        slottingCandidate('FAR', distance: 80.0),
        slottingCandidate('NEAR', distance: 2.0),
    ]);

    expect($ranked[0]->code)->toBe('NEAR');
});

it('descarta un bin sin capacidad suficiente en volumen', function (): void {
    $policy = new SlottingPolicy;
    // El SKU ocupa 0.5 m³ por unidad × 4 = 2.0 m³; el bin chico solo deja 1.0 m³ libre → se descarta.
    $ranked = $policy->rank(SkuProfile::of(SkuProfile::PRIORITY_NORMAL, null, 0.5), 4, [
        slottingCandidate('SMALL', remainingVolume: 1.0),
        slottingCandidate('BIG', remainingVolume: 5.0),
    ]);

    expect($ranked)->toHaveCount(1)
        ->and($ranked[0]->code)->toBe('BIG');
});

it('prefiere consolidar en un bin que ya contiene el mismo SKU', function (): void {
    $policy = new SlottingPolicy;
    // El bin que consolida está lejos; aun así gana al bin cercano que no contiene el SKU.
    $ranked = $policy->rank(SkuProfile::of(SkuProfile::PRIORITY_HOT), 1, [
        slottingCandidate('NEAR_EMPTY', distance: 1.0),
        slottingCandidate('FAR_SAME_SKU', distance: 200.0, stocksSku: true),
    ]);

    expect($ranked[0]->code)->toBe('FAR_SAME_SKU')
        ->and($ranked[0]->reason)->toContain('already stocks this SKU');
});

it('degrada sin coordenadas: rankea igual y no exige distancia', function (): void {
    $policy = new SlottingPolicy;
    $ranked = $policy->rank(SkuProfile::normal(), 1, [
        slottingCandidate('A'),
        slottingCandidate('B'),
    ]);

    // Sin distancia ni capacidad conocidas, ambos son válidos; orden determinista por código.
    expect($ranked)->toHaveCount(2)
        ->and($ranked[0]->code)->toBe('A')
        ->and($ranked[0]->reason)->toBe('Available bin');
});
