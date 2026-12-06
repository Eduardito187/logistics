<?php

declare(strict_types=1);

use Logistics\Execution\Domain\ValueObject\PaymentMethod;

// Medio de pago del cobro en destino (COD): enum string-backed case-insensitive.

it('tiene los cuatro medios de pago con su backing value', function (): void {
    expect(PaymentMethod::Cash->value)->toBe('cash')
        ->and(PaymentMethod::Qr->value)->toBe('qr')
        ->and(PaymentMethod::Transfer->value)->toBe('transfer')
        ->and(PaymentMethod::Card->value)->toBe('card');
});

it('resuelve el medio ignorando la caja (fromLoose)', function (): void {
    expect(PaymentMethod::fromLoose('CASH'))->toBe(PaymentMethod::Cash)
        ->and(PaymentMethod::fromLoose('Qr'))->toBe(PaymentMethod::Qr)
        ->and(PaymentMethod::tryFromLoose(' transfer '))->toBe(PaymentMethod::Transfer)
        ->and(PaymentMethod::tryFromLoose('bitcoin'))->toBeNull();
});

it('sigue validando: un medio inexistente lanza (fromLoose)', function (): void {
    PaymentMethod::fromLoose('bitcoin');
})->throws(ValueError::class);
