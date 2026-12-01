<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado de una parada dentro de la ruta del chofer. Pending hasta que el desenlace de la entrega del
 * envío la cierra: Completed si se entregó, Failed si el intento falló. Un estado terminal no vuelve a
 * Pending (la máquina de estados de la entrega ya gobierna los reintentos).
 */
enum RouteStopStatus: string
{
    use CaseInsensitiveEnum;

    /** Pendiente: el chofer todavía no la atendió. */
    case Pending = 'PENDING';

    /** Atendida con entrega exitosa. */
    case Completed = 'COMPLETED';

    /** Atendida con intento fallido. */
    case Failed = 'FAILED';

    /**
     * Sacada de esta ruta por un incidente MAYOR del camión: el envío se replanifica para el día
     * siguiente. No se volvió a entregar en esta ruta; es un cierre no exitoso que no cuenta como fallo.
     */
    case Rescheduled = 'RESCHEDULED';

    /**
     * El chofer la saltó temporalmente (nadie abrió, cerrado, mejor volver más tarde). No es terminal:
     * el chofer puede retomar la parada (vuelve a Pending) o se queda skipped hasta el cierre de ruta.
     */
    case Skipped = 'SKIPPED';

    /**
     * ¿Es un estado terminal (ya no pendiente)?
     */
    public function isTerminal(): bool
    {
        return !in_array($this, [self::Pending, self::Skipped], true);
    }

    /**
     * ¿Es una parada que el chofer necesita atender? (Pending o Skipped: ambas siguen en la ruta.)
     */
    public function needsAttention(): bool
    {
        return in_array($this, [self::Pending, self::Skipped], true);
    }
}
