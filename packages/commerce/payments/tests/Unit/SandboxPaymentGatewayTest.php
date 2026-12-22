<?php

declare(strict_types=1);

use Commerce\Payments\Domain\ValueObject\Money;
use Commerce\Payments\Domain\ValueObject\PaymentId;
use Commerce\Payments\Domain\ValueObject\PaymentIntent;
use Commerce\Payments\Domain\ValueObject\PaymentMethod;
use Commerce\Payments\Infrastructure\Gateway\SandboxPaymentGateway;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Simulador SANDBOX: desenlace determinista y configurable, sin I/O externo. Lógica pura: no se salta.
 */
function sandboxIntent(PaymentMethod $method, int $cents = 125000, ?PaymentId $id = null): PaymentIntent
{
    return PaymentIntent::of(
        $id ?? PaymentId::generate(),
        Uuid::generate(),
        Money::of($cents),
        $method,
    );
}

it('autoriza en el acto un método síncrono (tarjeta) con referencia SBX', function (): void {
    $gateway = new SandboxPaymentGateway;
    $instruction = $gateway->initiate(sandboxIntent(PaymentMethod::Card));

    expect($instruction->isDeclined())->toBeFalse()
        ->and($instruction->asyncConfirmation)->toBeFalse()
        ->and($instruction->reference)->toStartWith('SBX-CARD-')
        ->and($instruction->checkoutUrl)->not->toBeNull();
});

it('deja PENDIENTE un método async (QR BCB) con qrPayload e instrucciones', function (): void {
    $gateway = new SandboxPaymentGateway;
    $instruction = $gateway->initiate(sandboxIntent(PaymentMethod::QrBcb));

    expect($instruction->isDeclined())->toBeFalse()
        ->and($instruction->asyncConfirmation)->toBeTrue()
        ->and($instruction->reference)->toStartWith('SBX-QR_BCB-')
        ->and($instruction->qrPayload)->not->toBeNull()
        ->and($instruction->checkoutUrl)->not->toBeNull();
});

it('es determinista: la misma intención (mismo id de pago) produce la misma referencia', function (): void {
    $gateway = new SandboxPaymentGateway;
    $id = PaymentId::generate();

    $a = $gateway->initiate(sandboxIntent(PaymentMethod::Card, 1000, $id));
    $b = $gateway->initiate(sandboxIntent(PaymentMethod::Card, 1000, $id));

    expect($a->reference)->toBe($b->reference);
});

it('rechaza en el acto cuando la config pide decline (método síncrono)', function (): void {
    $gateway = new SandboxPaymentGateway(defaultOutcome: 'decline');
    $instruction = $gateway->initiate(sandboxIntent(PaymentMethod::Card));

    expect($instruction->isDeclined())->toBeTrue()
        ->and($instruction->declineReason)->toBe('sandbox_declined');
});

it('rechaza por el monto centinela de forma determinista', function (): void {
    $gateway = new SandboxPaymentGateway(declineAmountCents: 66600);

    expect($gateway->initiate(sandboxIntent(PaymentMethod::Card, 66600))->isDeclined())->toBeTrue()
        ->and($gateway->initiate(sandboxIntent(PaymentMethod::Card, 66601))->isDeclined())->toBeFalse();
});
