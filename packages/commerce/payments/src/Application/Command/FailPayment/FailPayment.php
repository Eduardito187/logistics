<?php

declare(strict_types=1);

namespace Commerce\Payments\Application\Command\FailPayment;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de marcar un pago como fallido (la pasarela rechazó el cobro), con el motivo legible.
 *
 * El pago se identifica por su `paymentId` o, si la notificación solo trae la orden, por `orderId`
 * (al menos uno de los dos es obligatorio), igual que CapturePayment — el webhook de la pasarela a veces
 * referencia la orden en vez del pago.
 */
final readonly class FailPayment implements Command
{
    public function __construct(
        public string $reason,
        public ?string $paymentId = null,
        public ?string $orderId = null,
    ) {}
}
