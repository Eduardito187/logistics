<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado de la ruta del chofer a lo largo de la jornada. Lo gobierna el agregado VehicleRoute: cada
 * parada que se completa (o falla) mueve la ruta de Planned a InProgress, y a Completed cuando ya no
 * queda ninguna parada pendiente.
 */
enum RouteStatus: string
{
    use CaseInsensitiveEnum;

    /** Armada pero todavía sin ninguna parada atendida. */
    case Planned = 'PLANNED';

    /** En curso: al menos una parada atendida, con pendientes todavía. */
    case InProgress = 'IN_PROGRESS';

    /** Terminada con éxito: TODAS las paradas resolubles quedaron entregadas, sin fallidas ni pendientes. */
    case Completed = 'COMPLETED';

    /**
     * Cerrada con excepciones: la ruta terminó (ya no avanza) pero NO todas las paradas se entregaron:
     * quedaron fallidas, replanificadas o sin atender. Es terminal como Completed (el camión puede volver
     * a salir con una ruta nueva), pero deja explícito que el reparto no fue completo.
     */
    case ClosedWithExceptions = 'CLOSED_WITH_EXCEPTIONS';

    /**
     * Suspendida por un incidente MAYOR del camión (accidente/avería grave): la ruta se detiene y sus
     * paradas pendientes se reprograman para el día siguiente. No vuelve a avanzar en esta jornada.
     */
    case Suspended = 'SUSPENDED';

    /**
     * ¿La ruta llegó a un cierre terminal? Completed (entregada por completo) y ClosedWithExceptions (cerrada con
     * fallidas/replanificadas/no entregadas) son terminales: el camión puede volver a salir con una ruta
     * nueva. Suspended NO es terminal (la ruta sigue bloqueada esa jornada).
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Completed, self::ClosedWithExceptions], true);
    }
}
