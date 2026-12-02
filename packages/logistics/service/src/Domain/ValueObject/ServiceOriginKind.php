<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * De qué nace una orden de servicio cuando no es independiente: de un pedido o de un envío. La referencia
 * entre contextos es por valor legible (order_reference / shipment ref), no por FK: service no se acopla a
 * orders ni a shipments.
 */
enum ServiceOriginKind: string
{
    use CaseInsensitiveEnum;

    /** Nace de un pedido (p. ej. instalar lo comprado). */
    case Order = 'order';

    /** Nace de un envío entregado (p. ej. reparar lo recibido). */
    case Shipment = 'shipment';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Order => 'Order',
            self::Shipment => 'Shipment',
        };
    }
}
