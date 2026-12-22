<?php

declare(strict_types=1);

namespace Commerce\Payments\Infrastructure\Providers;

use Commerce\Payments\Application\Command\CapturePayment\CapturePayment;
use Commerce\Payments\Application\Command\CapturePayment\CapturePaymentHandler;
use Commerce\Payments\Application\Command\FailPayment\FailPayment;
use Commerce\Payments\Application\Command\FailPayment\FailPaymentHandler;
use Commerce\Payments\Application\Command\InitiatePayment\InitiatePayment;
use Commerce\Payments\Application\Command\InitiatePayment\InitiatePaymentHandler;
use Commerce\Payments\Application\Command\RefundPayment\RefundPayment;
use Commerce\Payments\Application\Command\RefundPayment\RefundPaymentHandler;
use Commerce\Payments\Application\Query\GetPayment\GetPayment;
use Commerce\Payments\Application\Query\GetPayment\GetPaymentHandler;
use Commerce\Payments\Application\Query\GetPaymentByOrder\GetPaymentByOrder;
use Commerce\Payments\Application\Query\GetPaymentByOrder\GetPaymentByOrderHandler;
use Commerce\Payments\Application\Query\ListPayments\ListPayments;
use Commerce\Payments\Application\Query\ListPayments\ListPaymentsHandler;
use Commerce\Payments\Domain\Contract\PaymentGateway;
use Commerce\Payments\Domain\Contract\PaymentRepository;
use Commerce\Payments\Domain\Contract\WebhookSignatureVerifier;
use Commerce\Payments\Infrastructure\Gateway\QrBcbPaymentGateway;
use Commerce\Payments\Infrastructure\Gateway\SandboxPaymentGateway;
use Commerce\Payments\Infrastructure\Gateway\StubPaymentGateway;
use Commerce\Payments\Infrastructure\Persistence\Eloquent\Repository\EloquentPaymentRepository;
use Commerce\Payments\Infrastructure\Webhook\HmacWebhookSignatureVerifier;
use Illuminate\Support\ServiceProvider;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Payments (frente comercial, EC-F0-07 / ADR 018).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto.
 */
final class PaymentsServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        InitiatePayment::class => InitiatePaymentHandler::class,
        CapturePayment::class => CapturePaymentHandler::class,
        FailPayment::class => FailPaymentHandler::class,
        RefundPayment::class => RefundPaymentHandler::class,
        GetPayment::class => GetPaymentHandler::class,
        GetPaymentByOrder::class => GetPaymentByOrderHandler::class,
        ListPayments::class => ListPaymentsHandler::class,
    ];

    /**
     * Pasarelas disponibles por clave de env `PAYMENTS_GATEWAY`. El default (stub) aprueba siempre.
     *
     * @var array<string, class-string<PaymentGateway>>
     */
    private const GATEWAYS = [
        'stub' => StubPaymentGateway::class,
        'sandbox' => SandboxPaymentGateway::class,
        'qr_bcb' => QrBcbPaymentGateway::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/payments.php', 'commerce_payments');

        $this->app->bind(PaymentRepository::class, EloquentPaymentRepository::class);

        // El sandbox toma sus parámetros de config (no se autoresuelven solos): binding explícito. Es el
        // simulador determinista del checkout; nunca hace I/O externo.
        $this->app->bind(SandboxPaymentGateway::class, static function (): SandboxPaymentGateway {
            $outcome = config('commerce_payments.sandbox.default_outcome');
            $decline = config('commerce_payments.sandbox.decline_amount_cents');
            $checkout = config('commerce_payments.sandbox.checkout_base_url');

            return new SandboxPaymentGateway(
                defaultOutcome: $outcome === 'decline' ? 'decline' : 'authorize',
                declineAmountCents: is_numeric($decline) ? (int) $decline : null,
                checkoutBaseUrl: is_string($checkout) && $checkout !== '' ? $checkout : 'https://sandbox.payments.local/checkout',
            );
        });

        // El binding de la pasarela se elige por config (que lee PAYMENTS_GATEWAY); default: Stub
        // (open-source, sin servicios de pago). env() solo vive en el archivo de config (regla del proyecto).
        $key = is_string($gateway = config('commerce_payments.gateway', 'stub')) ? $gateway : 'stub';
        $this->app->bind(PaymentGateway::class, self::GATEWAYS[$key] ?? StubPaymentGateway::class);

        // Verificador de firma del webhook entrante: HMAC-SHA256 con el secreto de config (compartido con
        // el proveedor). Sin secreto el webhook queda cerrado (falla segura en el propio verificador).
        $this->app->bind(WebhookSignatureVerifier::class, static function (): HmacWebhookSignatureVerifier {
            $secret = config('commerce_payments.webhook.secret');

            return new HmacWebhookSignatureVerifier(is_string($secret) ? $secret : '');
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
    }
}
