<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Medio de pago con el que se cobró una entrega (COD). Propio del contexto (no depende de execution).
 *
 * Solo `cash` es efectivo que la caja debe cuadrar físicamente; `qr`, `transfer` y `card` quedan
 * registrados en la sesión para trazabilidad, pero la conciliación de efectivo contado se compara contra
 * el total cobrado de la jornada.
 */
enum PaymentMethod: string
{
    use CaseInsensitiveEnum;

    /** Efectivo en mano del actor que cobró. */
    case Cash = 'cash';

    /** Pago por código QR. */
    case Qr = 'qr';

    /** Transferencia bancaria. */
    case Transfer = 'transfer';

    /** Tarjeta de débito/crédito. */
    case Card = 'card';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Qr => 'QR',
            self::Transfer => 'Transfer',
            self::Card => 'Card',
        };
    }
}
