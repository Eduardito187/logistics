<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Medio con que el cliente pagó el COBRO EN DESTINO (COD) al recibir el pedido: efectivo, QR, transferencia
 * o tarjeta. Es un dato de la entrega: quién concilia la caja (tesorería) o liquida al transportista lo
 * consume del evento `execution.payment_collected`.
 *
 * Usa `CaseInsensitiveEnum`: `fromLoose()`/`tryFromLoose()` aceptan 'CASH'/'cash'/'Cash' (la app y la ingesta
 * a veces mandan la caja distinta al backing value) y siguen validando.
 */
enum PaymentMethod: string
{
    use CaseInsensitiveEnum;

    /** Efectivo entregado en mano al chofer. */
    case Cash = 'cash';

    /** Pago por QR (billetera / banca móvil) en el punto de entrega. */
    case Qr = 'qr';

    /** Transferencia bancaria confirmada contra la entrega. */
    case Transfer = 'transfer';

    /** Tarjeta de débito/crédito cobrada con el datáfono del chofer. */
    case Card = 'card';
}
