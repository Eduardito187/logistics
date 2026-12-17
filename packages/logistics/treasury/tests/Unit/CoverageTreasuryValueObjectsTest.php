<?php

declare(strict_types=1);

use Logistics\Treasury\Domain\ValueObject\CashSessionStatus;
use Logistics\Treasury\Domain\ValueObject\PaymentMethod;

/**
 * Cobertura pura (sin BD) de los value objects enum del contexto Treasury: valores estables (contrato con
 * la base), resolución case-insensitive (trait CaseInsensitiveEnum) y etiqueta en inglés para el admin.
 */
it('expone los valores estables de cada estado de sesión de caja', function (): void {
    expect(CashSessionStatus::Open->value)->toBe('open')
        ->and(CashSessionStatus::Reconciled->value)->toBe('reconciled')
        ->and(CashSessionStatus::from('open'))->toBe(CashSessionStatus::Open)
        ->and(CashSessionStatus::from('reconciled'))->toBe(CashSessionStatus::Reconciled);
});

it('rotula cada estado de caja en inglés', function (): void {
    expect(CashSessionStatus::Open->label())->toBe('Open')
        ->and(CashSessionStatus::Reconciled->label())->toBe('Reconciled');
});

it('resuelve el estado de caja ignorando la caja y los espacios', function (): void {
    expect(CashSessionStatus::fromLoose('OPEN'))->toBe(CashSessionStatus::Open)
        ->and(CashSessionStatus::fromLoose('  Reconciled  '))->toBe(CashSessionStatus::Reconciled)
        ->and(CashSessionStatus::tryFromLoose('reconciled'))->toBe(CashSessionStatus::Reconciled)
        ->and(CashSessionStatus::tryFromLoose('inexistente'))->toBeNull()
        ->and(CashSessionStatus::tryFromLoose(null))->toBeNull();
});

it('falla al resolver un estado de caja inexistente', function (): void {
    CashSessionStatus::fromLoose('cerrada');
})->throws(ValueError::class);

it('cubre cada caso del enum de estado de caja', function (): void {
    expect(CashSessionStatus::cases())->toHaveCount(2);
});

it('expone los valores estables de cada medio de pago', function (): void {
    expect(PaymentMethod::Cash->value)->toBe('cash')
        ->and(PaymentMethod::Qr->value)->toBe('qr')
        ->and(PaymentMethod::Transfer->value)->toBe('transfer')
        ->and(PaymentMethod::Card->value)->toBe('card');
});

it('rotula cada medio de pago en inglés', function (): void {
    expect(PaymentMethod::Cash->label())->toBe('Cash')
        ->and(PaymentMethod::Qr->label())->toBe('QR')
        ->and(PaymentMethod::Transfer->label())->toBe('Transfer')
        ->and(PaymentMethod::Card->label())->toBe('Card');
});

it('resuelve el medio de pago ignorando la caja', function (): void {
    expect(PaymentMethod::fromLoose('CASH'))->toBe(PaymentMethod::Cash)
        ->and(PaymentMethod::tryFromLoose('Qr'))->toBe(PaymentMethod::Qr)
        ->and(PaymentMethod::tryFromLoose('bitcoin'))->toBeNull();
});

it('cubre cada caso del enum de medio de pago', function (): void {
    expect(PaymentMethod::cases())->toHaveCount(4);
});
