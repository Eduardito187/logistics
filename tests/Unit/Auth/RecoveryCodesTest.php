<?php

declare(strict_types=1);

use App\Auth\TwoFactor\RecoveryCodes;

/**
 * Generador de códigos de recuperación 2FA: formato legible XXXX-XXXX, alfabeto sin caracteres ambiguos.
 */
it('genera la cantidad pedida de códigos con formato XXXX-XXXX', function (): void {
    $codes = RecoveryCodes::generate(5);

    expect($codes)->toHaveCount(5);
    foreach ($codes as $code) {
        expect($code)->toMatch('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/');
    }
});

it('usa 8 códigos por default', function (): void {
    expect(RecoveryCodes::generate())->toHaveCount(8);
});

it('genera al menos un código aunque se pida 0 o negativo', function (): void {
    expect(RecoveryCodes::generate(0))->toHaveCount(1)
        ->and(RecoveryCodes::generate(-3))->toHaveCount(1);
});

it('nunca usa caracteres ambiguos (0 O 1 I L)', function (): void {
    $all = implode('', RecoveryCodes::generate(50));

    expect($all)->not->toContain('0')
        ->and($all)->not->toContain('O')
        ->and($all)->not->toContain('1')
        ->and($all)->not->toContain('I')
        ->and($all)->not->toContain('L');
});
