<?php

declare(strict_types=1);

namespace Commerce\Payments\Domain\Contract;

use Commerce\Payments\Domain\ValueObject\PaymentInstruction;
use Commerce\Payments\Domain\ValueObject\PaymentIntent;

/**
 * Puerto de pasarela de pago: el contrato detrás del cual se enchufan los proveedores.
 *
 * El dominio solo conoce esta interfaz; la implementación (stub, sandbox, QR BCB, etc.) vive en
 * Infrastructure y actúa como anti-corruption layer del proveedor.
 *
 * `initiate` ARRANCA el cobro de una intención y devuelve sus instrucciones (ver {@see PaymentInstruction}):
 * autorizado en línea, pendiente de confirmación async (con URL/QR a mostrar al cliente), o rechazado.
 * La CONFIRMACIÓN de los flujos async NO vuelve por este puerto: llega como una notificación entrante del
 * proveedor (webhook) que, verificada su firma, despacha CapturePayment/FailPayment por el CommandBus.
 * Nunca lanza HTTP síncrono del dominio: la implementación encapsula el I/O (y el real va por adaptador).
 */
interface PaymentGateway
{
    public function initiate(PaymentIntent $intent): PaymentInstruction;
}
