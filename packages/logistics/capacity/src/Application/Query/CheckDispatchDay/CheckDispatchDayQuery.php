<?php

declare(strict_types=1);

namespace Logistics\Capacity\Application\Query\CheckDispatchDay;

use Logistics\Shared\Application\Query\Query;

/**
 * Pregunta si un (alcance, fecha) está disponible para despacho: si está bloqueado (feriado u otro
 * motivo, propio o global) y si cae dentro del horizonte activo de cupos. `municipalityId` null consulta
 * el alcance global. Con `zoneId` (eje alternativo) el horizonte evaluado es el de la zona; el bloqueo,
 * al no haber calendario de bloqueos por zona, se evalúa contra el alcance global.
 */
final readonly class CheckDispatchDayQuery implements Query
{
    public function __construct(
        public string $date,
        public ?string $municipalityId = null,
        public ?string $zoneId = null,
    ) {}
}
