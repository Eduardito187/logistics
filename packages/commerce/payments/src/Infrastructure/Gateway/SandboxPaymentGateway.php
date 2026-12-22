<?php

declare(strict_types=1);

namespace Commerce\Payments\Infrastructure\Gateway;

use Commerce\Payments\Domain\Contract\PaymentGateway;
use Commerce\Payments\Domain\ValueObject\PaymentInstruction;
use Commerce\Payments\Domain\ValueObject\PaymentIntent;
use Commerce\Payments\Domain\ValueObject\PaymentMethod;

/**
 * Pasarela SANDBOX: simula el ciclo real de una pasarela de forma DETERMINISTA y CONFIGURABLE, SIN
 * llamar a ningún servicio externo. Es ANDAMIAJE para probar el checkout de punta a punta antes de
 * tener el proveedor real; NO es una integración productiva.
 *
 * Qué simula, imitando el comportamiento de un proveedor real:
 *   - Métodos ASÍNCRONOS (QR Simple del BCB, transferencia): devuelve una instrucción PENDIENTE con una
 *     `checkoutUrl` y un `qrPayload` sintéticos. El pago queda Pending; su desenlace (captura/fallo) se
 *     simula por el WEBHOOK de confirmación (ver PaymentWebhookController), que firma su cuerpo con el
 *     secreto del sandbox. Así se ejercita el camino async completo (initiate → webhook → capture).
 *   - Métodos SÍNCRONOS (tarjeta, efectivo): autoriza en el acto, SALVO que la config pida rechazar o que
 *     el monto coincida con el "centinela de rechazo" (para forzar un fallo determinista en demos/tests).
 *
 * Determinismo: la referencia se deriva del id del pago (misma intención → misma referencia), sin azar.
 * Configurable por `commerce_payments.sandbox` (ver config/payments.php). Las dependencias llegan por el
 * constructor (resueltas de config en el provider): nada de `config()`/`env()` dentro de la clase
 * (octane-safe, sin estado global).
 */
final readonly class SandboxPaymentGateway implements PaymentGateway
{
    /**
     * @param 'authorize'|'decline' $defaultOutcome     desenlace de los métodos síncronos cuando no hay centinela
     * @param ?int                  $declineAmountCents monto EXACTO (en centavos) que fuerza un rechazo determinista; null = sin centinela
     * @param string                $checkoutBaseUrl    base de la URL de checkout sintética
     */
    public function __construct(
        private string $defaultOutcome = 'authorize',
        private ?int $declineAmountCents = null,
        private string $checkoutBaseUrl = 'https://sandbox.payments.local/checkout',
    ) {}

    public function initiate(PaymentIntent $intent): PaymentInstruction
    {
        $reference = $this->syntheticRef($intent);

        if ($this->isAsync($intent->method)) {
            return PaymentInstruction::pending(
                $reference,
                qrPayload: $this->syntheticQr($reference, $intent),
                checkoutUrl: $this->checkoutUrl($reference),
            );
        }

        if ($this->shouldDecline($intent)) {
            return PaymentInstruction::declined('sandbox_declined');
        }

        return PaymentInstruction::authorized($reference, $this->checkoutUrl($reference));
    }

    /**
     * Los métodos QR/transferencia confirman DESPUÉS (async, por webhook); tarjeta/efectivo, en el acto.
     */
    private function isAsync(PaymentMethod $method): bool
    {
        return $method === PaymentMethod::QrBcb || $method === PaymentMethod::BankTransfer;
    }

    /**
     * Rechazo determinista de un flujo síncrono: por config global o por el monto centinela.
     */
    private function shouldDecline(PaymentIntent $intent): bool
    {
        if ($this->declineAmountCents !== null && $intent->amount->cents === $this->declineAmountCents) {
            return true;
        }

        return $this->defaultOutcome === 'decline';
    }

    /**
     * Referencia sintética y DETERMINISTA por pago (no es un dato real de proveedor).
     */
    private function syntheticRef(PaymentIntent $intent): string
    {
        $suffix = strtoupper(substr(str_replace('-', '', $intent->paymentId->toString()), 0, 12));

        return 'SBX-'.strtoupper($intent->method->value).'-'.$suffix;
    }

    /**
     * Carga del QR sintética y determinista (no es un QR válido del BCB; solo imita su forma opaca).
     */
    private function syntheticQr(string $reference, PaymentIntent $intent): string
    {
        return base64_encode($reference.'|'.$intent->amount->cents.'|'.$intent->amount->currency);
    }

    private function checkoutUrl(string $reference): string
    {
        return rtrim($this->checkoutBaseUrl, '/').'/'.rawurlencode($reference);
    }
}
