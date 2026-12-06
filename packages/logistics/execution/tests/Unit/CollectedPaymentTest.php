<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\CollectedPayment;
use Logistics\Execution\Domain\ValueObject\PaymentMethod;

// Cobro en destino (COD): VO inmutable con medio, monto en centavos y moneda (BOB por defecto).

it('arma un cobro válido con moneda por defecto BOB', function (): void {
    $payment = CollectedPayment::of(PaymentMethod::Cash, 15000);

    expect($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->amountCents)->toBe(15000)
        ->and($payment->currency)->toBe('BOB')
        ->and($payment->toArray())->toBe(['method' => 'cash', 'amount_cents' => 15000, 'currency' => 'BOB']);
});

it('normaliza la moneda a mayúsculas y la toma como dada', function (): void {
    expect(CollectedPayment::of(PaymentMethod::Qr, 500, 'usd')->currency)->toBe('USD');
});

it('rechaza un monto cero o negativo', function (int $amount): void {
    CollectedPayment::of(PaymentMethod::Card, $amount);
})->throws(ExecutionException::class)->with([0, -1, -999]);

it('construye desde primitivos (fromArray), con el medio case-insensitive', function (): void {
    $payment = CollectedPayment::fromArray(['method' => 'TRANSFER', 'amount_cents' => 2500, 'currency' => 'bob']);

    expect($payment->method)->toBe(PaymentMethod::Transfer)
        ->and($payment->amountCents)->toBe(2500)
        ->and($payment->currency)->toBe('BOB');
});

it('fromArray acepta el monto como string de dígitos', function (): void {
    expect(CollectedPayment::fromArray(['method' => 'cash', 'amount_cents' => '3000'])->amountCents)->toBe(3000);
});

it('fromArray rechaza un monto no numérico', function (): void {
    CollectedPayment::fromArray(['method' => 'cash', 'amount_cents' => 'mucho']);
})->throws(ExecutionException::class);

it('compara por valor (equals)', function (): void {
    $a = CollectedPayment::of(PaymentMethod::Cash, 100);
    $b = CollectedPayment::of(PaymentMethod::Cash, 100);
    $c = CollectedPayment::of(PaymentMethod::Qr, 100);

    expect($a->equals($b))->toBeTrue()->and($a->equals($c))->toBeFalse();
});
