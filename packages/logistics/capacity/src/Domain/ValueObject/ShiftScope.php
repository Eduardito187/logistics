<?php

declare(strict_types=1);

namespace Logistics\Capacity\Domain\ValueObject;

use Logistics\Capacity\Domain\Exception\CapacityException;

/**
 * Ámbito de un catálogo de turnos de servicio: entregas a cliente final (flota propia) o
 * transportadoras (tercerizado). Cada ámbito versiona sus turnos por municipio de forma independiente,
 * de modo que la operación de entrega y la del tercero no comparten horarios.
 */
enum ShiftScope: string
{
    case Delivery = 'delivery';
    case Carrier = 'carrier';

    /**
     * Resuelve el ámbito a partir de un string laxo (ignora caja y espacios). Lanza si no es válido.
     */
    public static function fromLoose(string $value): self
    {
        $normalized = strtolower(trim($value));

        return self::tryFrom($normalized)
            ?? throw CapacityException::because("ámbito de turnos inválido (delivery|carrier): {$value}");
    }
}
