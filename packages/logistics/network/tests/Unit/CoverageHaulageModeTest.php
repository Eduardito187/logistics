<?php

declare(strict_types=1);

use Logistics\Network\Domain\ValueObject\HaulageMode;

/**
 * Cobertura pura (sin BD) del enum HaulageMode: la decisión de acarreo a nivel envío.
 * Ejercita cada case, from/tryFrom, el factory case-insensitive, label() y las constantes de tramo.
 */
it('resuelve y etiqueta cada modo de acarreo', function (): void {
    expect(HaulageMode::from('own_fleet'))->toBe(HaulageMode::OwnFleet)
        ->and(HaulageMode::from('outsourced'))->toBe(HaulageMode::Outsourced)
        ->and(HaulageMode::tryFrom('nope'))->toBeNull()
        ->and(HaulageMode::OwnFleet->label())->toBe('Own fleet')
        ->and(HaulageMode::Outsourced->label())->toBe('Outsourced');
});

it('acepta el modo de acarreo en cualquier caja (case-insensitive)', function (): void {
    expect(HaulageMode::fromLoose('OWN_FLEET'))->toBe(HaulageMode::OwnFleet)
        ->and(HaulageMode::fromLoose(' Outsourced '))->toBe(HaulageMode::Outsourced)
        ->and(HaulageMode::tryFromLoose('outsourced'))->toBe(HaulageMode::Outsourced)
        ->and(HaulageMode::tryFromLoose(null))->toBeNull()
        ->and(HaulageMode::tryFromLoose('basura'))->toBeNull();
});

it('expone las constantes de acarreo concreto por tramo', function (): void {
    expect(HaulageMode::LEG_OWN_FLEET)->toBe('own_fleet')
        ->and(HaulageMode::LEG_THIRD_PARTY)->toBe('third_party');
});
