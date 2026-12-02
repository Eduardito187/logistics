<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado de una lista de picking: recién armada (OPEN), con al menos un bulto recogido (PICKING) o
 * completa (CLOSED). El cierre ocurre cuando todos los bultos de la lista fueron recogidos.
 */
enum PickStatus: string
{
    use CaseInsensitiveEnum;

    /** Lista armada; todavía no se recogió ningún bulto. */
    case Open = 'OPEN';

    /** Al menos un bulto recogido; aún quedan pendientes. */
    case Picking = 'PICKING';

    /** Todos los bultos de la lista fueron recogidos. */
    case Closed = 'CLOSED';
}
