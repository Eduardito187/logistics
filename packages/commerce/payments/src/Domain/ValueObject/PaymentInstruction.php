<?php

declare(strict_types=1);

namespace Commerce\Payments\Domain\ValueObject;

use Commerce\Payments\Domain\Exception\PaymentsException;

/**
 * Instrucción de cobro que devuelve el puerto `PaymentGateway::initiate()`: el resultado de ARRANCAR el
 * cobro de una intención contra la pasarela.
 *
 * Modela el ciclo real de una pasarela: iniciar un cobro no siempre lo confirma en el acto. Según el
 * método y el proveedor, la respuesta es una de tres:
 *   - AUTORIZADO en línea (p. ej. tarjeta): la pasarela aprobó ya; `asyncConfirmation` es false y hay
 *     `reference`. El pago queda Authorized a la espera de la captura.
 *   - PENDIENTE async (p. ej. QR Simple del BCB, transferencia): la pasarela entrega instrucciones para
 *     que el cliente pague (una `checkoutUrl` a la que redirigir y/o un `qrPayload` a renderizar) y la
 *     confirmación llega DESPUÉS por el webhook (→ CapturePayment/FailPayment). El pago queda Pending.
 *   - RECHAZADO en el acto (solo flujos síncronos): `declineReason` lleva el motivo legible.
 *
 * Es un value object inmutable. La `reference` es el único dato del proveedor que se persiste (PCI: nunca
 * datos de tarjeta). `checkoutUrl`/`qrPayload` son instrucciones efímeras para el storefront.
 */
final readonly class PaymentInstruction
{
    private function __construct(
        public string $reference,
        public bool $asyncConfirmation,
        public ?string $checkoutUrl,
        public ?string $qrPayload,
        public ?string $declineReason,
    ) {}

    /**
     * Autorizado en línea: la pasarela aprobó el cobro en el acto (confirmación síncrona).
     */
    public static function authorized(string $reference, ?string $checkoutUrl = null): self
    {
        return new self(self::requireReference($reference), false, self::clean($checkoutUrl), null, null);
    }

    /**
     * Pendiente: el cliente aún debe pagar; la confirmación llega async por el webhook. Lleva las
     * instrucciones del proveedor (URL de checkout y/o carga del QR a renderizar).
     */
    public static function pending(string $reference, ?string $qrPayload = null, ?string $checkoutUrl = null): self
    {
        return new self(self::requireReference($reference), true, self::clean($checkoutUrl), self::clean($qrPayload), null);
    }

    /**
     * Rechazado en el acto por la pasarela (solo flujos síncronos). No hay referencia de cobro.
     */
    public static function declined(string $reason): self
    {
        $reason = trim($reason);
        if ($reason === '') {
            $reason = 'declined';
        }

        return new self('', false, null, null, $reason);
    }

    /**
     * ¿La pasarela rechazó el cobro en el acto?
     */
    public function isDeclined(): bool
    {
        return $this->declineReason !== null;
    }

    /**
     * Forma primitiva para devolver las instrucciones al storefront (nunca el objeto de dominio).
     *
     * @return array{reference: string, async_confirmation: bool, checkout_url: ?string, qr_payload: ?string, decline_reason: ?string}
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'async_confirmation' => $this->asyncConfirmation,
            'checkout_url' => $this->checkoutUrl,
            'qr_payload' => $this->qrPayload,
            'decline_reason' => $this->declineReason,
        ];
    }

    private static function requireReference(string $reference): string
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw PaymentsException::because('Una instrucción de cobro exige una referencia del proveedor.');
        }

        return $reference;
    }

    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
