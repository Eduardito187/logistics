<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Estado de ciclo de vida de una reserva de picking (W-002/W-088):
 *   - Active:    la reserva compromete stock disponible, a la espera de confirmarse o liberarse.
 *   - Confirmed: el pick se confirmó; la mercadería dejó físicamente el estante (estado terminal).
 *   - Released:  la reserva se liberó sin confirmar (pick cancelado/reprogramado); el stock volvió a estar
 *                disponible (estado terminal).
 *   - Expired:   el TTL venció y el barrido la liberó automáticamente (estado terminal).
 */
enum PickReservationStatus: string
{
    case Active = 'active';
    case Confirmed = 'confirmed';
    case Released = 'released';
    case Expired = 'expired';

    public static function fromString(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw WarehouseException::because("Estado de reserva de pick inválido: {$value}.");
    }

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    /**
     * ¿Es un estado terminal (ya resuelto: confirmado, liberado o vencido)?
     */
    public function isTerminal(): bool
    {
        return $this !== self::Active;
    }
}
