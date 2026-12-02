<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Tipo de orden de servicio técnico. No es solo entregar una caja: la plataforma cubre instalación,
 * entrega, despacho y reparación (R9/D5 del roadmap de fulfillment).
 */
enum ServiceType: string
{
    use CaseInsensitiveEnum;

    /** Instalación del producto en sitio (p. ej. instalar lo entregado). */
    case Install = 'install';

    /** Entrega atendida por un técnico (no el reparto estándar). */
    case Deliver = 'deliver';

    /** Despacho/retiro técnico en sitio. */
    case Dispatch = 'dispatch';

    /** Reparación de un producto en sitio o su diagnóstico. */
    case Repair = 'repair';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Install => 'Installation',
            self::Deliver => 'Delivery',
            self::Dispatch => 'Dispatch',
            self::Repair => 'Repair',
        };
    }
}
