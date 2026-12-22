<?php

declare(strict_types=1);

use Commerce\Payments\Application\Command\InitiatePayment\InitiatePayment;
use Commerce\Payments\Infrastructure\Persistence\Eloquent\Model\PaymentRecord;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Webhook de confirmación de la pasarela → command → evento, contra logistics_test. Verifica la FIRMA
 * (válida captura, inválida 403) y la idempotencia de la reentrega. Skip sin PostgreSQL.
 */
const PAYMENTS_WEBHOOK_FEATURE_SECRET = 'whsec_feature_0123456789abcdef';

beforeEach(function (): void {
    config(['commerce_payments.webhook.secret' => PAYMENTS_WEBHOOK_FEATURE_SECRET]);
    $this->commands = app(CommandBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, string>
 */
function paymentsSignedWebhookHeaders(array $payload, string $secret = PAYMENTS_WEBHOOK_FEATURE_SECRET): array
{
    return ['X-Payments-Signature' => hash_hmac('sha256', (string) json_encode($payload), $secret)];
}

function paymentsInitiateCardPayment(CommandBus $bus, string $orderId): void
{
    $bus->dispatch(new InitiatePayment(orderId: $orderId, amountCents: 125000, currency: 'BOB', method: 'card'));
}

it('captura el pago con una firma válida y encola payments.captured', function (): void {
    $orderId = Uuid::generate()->value;
    paymentsInitiateCardPayment($this->commands, $orderId);

    $payload = ['event' => 'captured', 'order_id' => $orderId, 'gateway_ref' => 'GW-HOOK-1'];

    $this->withoutMiddleware()
        ->postJson('/api/v1/integrations/payments/webhook', $payload, paymentsSignedWebhookHeaders($payload))
        ->assertStatus(202);

    $this->assertDatabaseHas('commerce_payments', [
        'order_id' => $orderId,
        'status' => 'captured',
        'gateway_ref' => 'GW-HOOK-1',
    ]);
    expect(DB::table('outbox_messages')->where('event_name', 'payments.captured')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('rechaza con 403 RFC 7807 una firma inválida y no toca el pago', function (): void {
    $orderId = Uuid::generate()->value;
    paymentsInitiateCardPayment($this->commands, $orderId);

    $payload = ['event' => 'captured', 'order_id' => $orderId, 'gateway_ref' => 'GW-HOOK-2'];

    $this->withoutMiddleware()
        ->postJson('/api/v1/integrations/payments/webhook', $payload, ['X-Payments-Signature' => 'deadbeef'])
        ->assertStatus(403)
        ->assertJsonPath('code', 'invalid_webhook_signature')
        ->assertJsonPath('detail', 'The webhook signature is missing or invalid.')
        ->assertJsonPath('error.message', 'The webhook signature is missing or invalid.');

    // El pago sigue sin capturar (quedó autorizado por el stub al iniciarse).
    expect(PaymentRecord::query()->where('order_id', $orderId)->where('status', 'captured')->count())->toBe(0);
});

it('es idempotente ante la reentrega del mismo webhook de captura', function (): void {
    $orderId = Uuid::generate()->value;
    paymentsInitiateCardPayment($this->commands, $orderId);

    $payload = ['event' => 'captured', 'order_id' => $orderId, 'gateway_ref' => 'GW-HOOK-3'];
    $headers = paymentsSignedWebhookHeaders($payload);

    $this->withoutMiddleware()->postJson('/api/v1/integrations/payments/webhook', $payload, $headers)->assertStatus(202);
    $this->withoutMiddleware()->postJson('/api/v1/integrations/payments/webhook', $payload, $headers)->assertStatus(202);

    expect(PaymentRecord::query()->where('order_id', $orderId)->where('status', 'captured')->count())->toBe(1);
});

it('marca el pago como fallido con un webhook de fallo firmado', function (): void {
    $orderId = Uuid::generate()->value;
    paymentsInitiateCardPayment($this->commands, $orderId);

    $payload = ['event' => 'failed', 'order_id' => $orderId, 'reason' => 'insufficient_funds'];

    $this->withoutMiddleware()
        ->postJson('/api/v1/integrations/payments/webhook', $payload, paymentsSignedWebhookHeaders($payload))
        ->assertStatus(202);

    $this->assertDatabaseHas('commerce_payments', ['order_id' => $orderId, 'status' => 'failed']);
    expect(DB::table('outbox_messages')->where('event_name', 'payments.failed')->count())
        ->toBeGreaterThanOrEqual(1);
});
