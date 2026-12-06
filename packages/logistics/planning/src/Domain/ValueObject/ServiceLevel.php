<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Nivel de servicio del envío visto por el motor de planificación: qué tan urgente es la entrega.
 *
 * Es un enum PROPIO de Planificación (no se acopla al contexto de Envíos por composer): se mapea desde el
 * string `service_level` del envío con `tryFromLoose`, tolerando cualquier caja y los envíos viejos que no
 * traen el dato (caen en Standard, el comportamiento de siempre).
 *
 * La `priority()` ordena las entregas urgentes primero SOLO dentro del día: Planificación nunca mueve la
 * fecha comprometida (eso es de Promise). Express y Same Day se empacan y se secuencian antes que Standard
 * a igualdad de zona/ventana/distancia; sin pisar las invariantes (un camión = un departamento) ni las
 * ventanas horarias donde existen.
 */
enum ServiceLevel: string
{
    use CaseInsensitiveEnum;

    /** Entrega estándar: sin urgencia, el comportamiento por defecto. */
    case Standard = 'standard';

    /** Entrega exprés: se prioriza frente a la estándar. */
    case Express = 'express';

    /** Entrega en el día: la máxima prioridad. */
    case SameDay = 'same_day';

    /**
     * Nivel por defecto cuando el envío no declara uno (envíos viejos o dato ausente): Standard.
     */
    public static function default(): self
    {
        return self::Standard;
    }

    /**
     * Resuelve el nivel desde el string del envío, tolerante: caja indistinta y, ante un valor ausente o
     * desconocido, cae en el default (Standard) sin romper la planificación.
     */
    public static function fromShipment(?string $value): self
    {
        return self::tryFromLoose($value) ?? self::default();
    }

    /**
     * Peso de prioridad para ordenar: a mayor número, antes se entrega. Standard=0, Express=1, SameDay=2.
     */
    public function priority(): int
    {
        return match ($this) {
            self::Standard => 0,
            self::Express => 1,
            self::SameDay => 2,
        };
    }

    /**
     * ¿Es un nivel prioritario (por encima del estándar)?
     */
    public function isPriority(): bool
    {
        return $this->priority() > 0;
    }
}
