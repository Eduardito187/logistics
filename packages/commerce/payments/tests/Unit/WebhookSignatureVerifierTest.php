<?php

declare(strict_types=1);

use Commerce\Payments\Infrastructure\Webhook\HmacWebhookSignatureVerifier;

/**
 * Verificación de la firma HMAC-SHA256 del webhook entrante: válida, inválida y reentrega (replay).
 * Es lógica pura (sin base de datos): no se salta.
 */
const PAYMENTS_WEBHOOK_UNIT_SECRET = 'whsec_sandbox_0123456789abcdef';

function paymentsSignPayload(string $payload, string $secret = PAYMENTS_WEBHOOK_UNIT_SECRET): string
{
    return hash_hmac('sha256', $payload, $secret);
}

it('acepta una firma válida sobre el cuerpo exacto', function (): void {
    $verifier = new HmacWebhookSignatureVerifier(PAYMENTS_WEBHOOK_UNIT_SECRET);
    $payload = '{"event":"captured","order_id":"o-1","gateway_ref":"GW-1"}';

    expect($verifier->verify($payload, paymentsSignPayload($payload)))->toBeTrue();
});

it('acepta el prefijo sha256= que usan varios proveedores', function (): void {
    $verifier = new HmacWebhookSignatureVerifier(PAYMENTS_WEBHOOK_UNIT_SECRET);
    $payload = '{"event":"captured"}';

    expect($verifier->verify($payload, 'sha256='.paymentsSignPayload($payload)))->toBeTrue();
});

it('rechaza una firma de otro cuerpo (cuerpo manipulado)', function (): void {
    $verifier = new HmacWebhookSignatureVerifier(PAYMENTS_WEBHOOK_UNIT_SECRET);
    $signed = paymentsSignPayload('{"event":"captured","amount":100}');

    // El atacante cambia el monto pero reusa la firma del cuerpo original.
    expect($verifier->verify('{"event":"captured","amount":999}', $signed))->toBeFalse();
});

it('rechaza una firma con secreto equivocado', function (): void {
    $verifier = new HmacWebhookSignatureVerifier(PAYMENTS_WEBHOOK_UNIT_SECRET);
    $payload = '{"event":"captured"}';

    expect($verifier->verify($payload, paymentsSignPayload($payload, 'otro-secreto')))->toBeFalse();
});

it('rechaza si falta la firma o está mal formada', function (): void {
    $verifier = new HmacWebhookSignatureVerifier(PAYMENTS_WEBHOOK_UNIT_SECRET);
    $payload = '{"event":"captured"}';

    expect($verifier->verify($payload, null))->toBeFalse()
        ->and($verifier->verify($payload, ''))->toBeFalse()
        ->and($verifier->verify($payload, 'no-es-hex'))->toBeFalse();
});

it('falla segura sin secreto configurado (webhook cerrado)', function (): void {
    $verifier = new HmacWebhookSignatureVerifier('');
    $payload = '{"event":"captured"}';

    // Aun presentando una firma "correcta" para secreto vacío, se rechaza: el webhook queda cerrado.
    expect($verifier->verify($payload, paymentsSignPayload($payload, '')))->toBeFalse();
});

it('una reentrega (replay) del mismo cuerpo firmado sigue verificando: la firma no se consume', function (): void {
    // La firma no trae antirreplay; la idempotencia la garantiza el agregado (capture/fail por referencia).
    $verifier = new HmacWebhookSignatureVerifier(PAYMENTS_WEBHOOK_UNIT_SECRET);
    $payload = '{"event":"captured","order_id":"o-7","gateway_ref":"GW-7"}';
    $signature = paymentsSignPayload($payload);

    expect($verifier->verify($payload, $signature))->toBeTrue()
        ->and($verifier->verify($payload, $signature))->toBeTrue();
});
