<?php

declare(strict_types=1);

use Logistics\Shipments\Domain\ValueObject\HaulageMode;

/**
 * Cobertura del value object HaulageMode (modo de acarreo de un tramo): flota propia vs. tercerizado.
 * Test PURO de dominio: cada caso, el parseo tolerante del trait y los predicados.
 */
it('expone los dos modos de acarreo con su valor estable', function (): void {
    expect(HaulageMode::OwnFleet->value)->toBe('own_fleet')
        ->and(HaulageMode::ThirdParty->value)->toBe('third_party')
        ->and(HaulageMode::cases())->toHaveCount(2);
});

it('parsea el valor exacto con from y tryFrom', function (): void {
    expect(HaulageMode::from('own_fleet'))->toBe(HaulageMode::OwnFleet)
        ->and(HaulageMode::tryFrom('third_party'))->toBe(HaulageMode::ThirdParty)
        ->and(HaulageMode::tryFrom('inexistente'))->toBeNull();
});

it('parsea ignorando la caja con el trait case-insensitive', function (): void {
    expect(HaulageMode::fromLoose('OWN_FLEET'))->toBe(HaulageMode::OwnFleet)
        ->and(HaulageMode::fromLoose('Third_Party'))->toBe(HaulageMode::ThirdParty)
        ->and(HaulageMode::tryFromLoose('  own_fleet  '))->toBe(HaulageMode::OwnFleet)
        ->and(HaulageMode::tryFromLoose('otra'))->toBeNull();
});

it('responde los predicados isOwnFleet / isThirdParty', function (): void {
    expect(HaulageMode::OwnFleet->isOwnFleet())->toBeTrue()
        ->and(HaulageMode::OwnFleet->isThirdParty())->toBeFalse()
        ->and(HaulageMode::ThirdParty->isThirdParty())->toBeTrue()
        ->and(HaulageMode::ThirdParty->isOwnFleet())->toBeFalse();
});
