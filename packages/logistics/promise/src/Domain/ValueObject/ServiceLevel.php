<?php

declare(strict_types=1);

namespace Logistics\Promise\Domain\ValueObject;

/**
 * Nivel de servicio del envío (contrato PIN de shipments): el estándar normal, el EXPRESS y el de mismo
 * día. En promise rige SOLO la elección de la ventana dentro del día ya comprometido: express y same_day
 * sesgan la elección hacia la ventana MÁS TEMPRANA disponible. La FECHA comprometida nunca se mueve por el
 * nivel de servicio (es un compromiso, R1.1).
 *
 * `standard` es el default y deja la elección idéntica a la histórica (balanceo + preferencia del cliente).
 */
enum ServiceLevel: string
{
    case Standard = 'standard';
    case Express = 'express';
    case SameDay = 'same_day';

    /**
     * Interpreta el nivel de servicio en primitivo del envío, tolerante a mayúsculas/espacios y al null.
     * Un valor desconocido o ausente cae a `standard` (el nivel seguro que no cambia la elección actual).
     */
    public static function fromLoose(?string $value): self
    {
        if ($value === null) {
            return self::Standard;
        }

        return self::tryFrom(strtolower(trim($value))) ?? self::Standard;
    }

    /**
     * ¿El nivel pide adelantar la ventana al momento más temprano del día (express o same_day)?
     */
    public function prefersEarliest(): bool
    {
        return $this !== self::Standard;
    }

    /**
     * ¿Debe elegirse DIRECTAMENTE la ventana más temprana con cupo (sin ponderar), por ser same_day?
     */
    public function demandsEarliest(): bool
    {
        return $this === self::SameDay;
    }
}
