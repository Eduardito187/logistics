<?php

declare(strict_types=1);

namespace Logistics\Shipments\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * NIVEL DE SERVICIO del envío (OLA 4): la promesa de rapidez con la que se compromete la entrega. De él
 * sale el SLA (minutos objetivo) y la prioridad en la planificación.
 *
 * CONTRATO (PIN): estos tres valores exactos (standard | express | same_day) los leen otros contextos
 * (planning / promise / treasury) por `service_level`; no cambiar ni renombrar sin coordinar aguas abajo.
 *
 * Por defecto `standard`: así todo pedido existente, y el B2C sin preferencia, sigue en nivel estándar.
 */
enum ServiceLevel: string
{
    use CaseInsensitiveEnum;

    /** Entrega estándar (sin apuro). Es el nivel por defecto. */
    case Standard = 'standard';

    /** Entrega rápida (express): prioridad alta en el ruteo. */
    case Express = 'express';

    /** Entrega en el mismo día (same day): la máxima prioridad. */
    case SameDay = 'same_day';

    /** Nivel por defecto cuando la fuente no lo informa. */
    public static function default(): self
    {
        return self::Standard;
    }

    /**
     * ¿Es un nivel PRIORITARIO (express o same_day)? Lo usa la planificación/promesa para resaltar y
     * ordenar primero estos envíos, y el admin para destacarlos.
     */
    public function isPriority(): bool
    {
        return $this === self::Express || $this === self::SameDay;
    }
}
