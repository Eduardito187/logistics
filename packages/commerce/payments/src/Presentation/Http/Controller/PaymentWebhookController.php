<?php

declare(strict_types=1);

namespace Commerce\Payments\Presentation\Http\Controller;

use Commerce\Payments\Application\Command\CapturePayment\CapturePayment;
use Commerce\Payments\Application\Command\FailPayment\FailPayment;
use Commerce\Payments\Presentation\Http\ApiController;
use Commerce\Payments\Presentation\Http\Request\PaymentWebhookRequest;
use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Recibe la confirmación de la pasarela (ya verificada su FIRMA en el request) y despacha el command
 * correspondiente al bus CQRS: `captured` → CapturePayment, `failed` → FailPayment.
 *
 * Ambos commands son idempotentes (el agregado no re-graba un desenlace ya aplicado), así que un webhook
 * reentregado no duplica el hecho ni la reacción aguas abajo. La referencia del pago es la clave de esa
 * idempotencia. El command no devuelve valor: la respuesta es un 202 de acuse. Nada de I/O externo acá.
 */
final class PaymentWebhookController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(PaymentWebhookRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $paymentId = $request->string('payment_id')->toString();
            $orderId = $request->string('order_id')->toString();
            $event = $request->string('event')->toString();

            $paymentId = $paymentId !== '' ? $paymentId : null;
            $orderId = $orderId !== '' ? $orderId : null;

            if ($event === 'failed') {
                $reason = $request->string('reason')->toString();
                $this->commands->dispatch(new FailPayment(
                    reason: $reason !== '' ? $reason : 'gateway_declined',
                    paymentId: $paymentId,
                    orderId: $orderId,
                ));
            } else {
                // Default y 'captured': confirma el cobro.
                $this->commands->dispatch(new CapturePayment(
                    gatewayRef: $request->string('gateway_ref')->toString(),
                    paymentId: $paymentId,
                    orderId: $orderId,
                ));
            }

            return $this->accepted([
                'event' => $event !== '' ? $event : 'captured',
                'payment_id' => $paymentId,
                'order_id' => $orderId,
            ]);
        });
    }
}
