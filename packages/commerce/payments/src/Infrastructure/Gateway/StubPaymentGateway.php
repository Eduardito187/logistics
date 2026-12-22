<?php

declare(strict_types=1);

namespace Commerce\Payments\Infrastructure\Gateway;

use Commerce\Payments\Domain\Contract\PaymentGateway;
use Commerce\Payments\Domain\ValueObject\PaymentInstruction;
use Commerce\Payments\Domain\ValueObject\PaymentIntent;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Pasarela stub: SIEMPRE autoriza en el acto y genera una referencia sintética. Para dev/tests.
 *
 * Es el default del contexto, coherente con el stack 100% open-source y sin servicios de pago
 * (ADR 013/014/015). Nunca hace I/O externo: solo fabrica una instrucción autorizada por intención.
 * El binding por config (ver PaymentsServiceProvider) permite enchufar otra pasarela sin tocar el dominio.
 */
final class StubPaymentGateway implements PaymentGateway
{
    public function initiate(PaymentIntent $intent): PaymentInstruction
    {
        return PaymentInstruction::authorized($this->syntheticRef($intent));
    }

    /**
     * Referencia sintética legible y única por intento (no es un dato real de proveedor).
     */
    private function syntheticRef(PaymentIntent $intent): string
    {
        $suffix = strtoupper(substr(str_replace('-', '', Uuid::generate()->value), 0, 12));

        return 'STUB-'.strtoupper($intent->method->value).'-'.$suffix;
    }
}
