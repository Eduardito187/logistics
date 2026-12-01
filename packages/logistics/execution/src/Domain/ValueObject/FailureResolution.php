<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Salida que se le da a una entrega fallida: qué pasa con el envío después del fallo.
 *
 * - Rescheduled: se reprograma para otro día (reutiliza la infraestructura de OLA 0.3).
 * - RetryToday: se reintenta en la misma jornada (el chofer vuelve o se reasigna).
 * - ReturnToWarehouse: el envío regresa al almacén (reingreso a recepción/stock).
 *
 * No es un estado de la entrega (esa sigue en Failed); es la decisión de operación que se toma
 * sobre el envío: lo que "sale" del fallo.
 */
enum FailureResolution: string
{
    use CaseInsensitiveEnum;

    case Rescheduled = 'RESCHEDULED';

    case RetryToday = 'RETRY_TODAY';

    case ReturnToWarehouse = 'RETURN_TO_WAREHOUSE';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
