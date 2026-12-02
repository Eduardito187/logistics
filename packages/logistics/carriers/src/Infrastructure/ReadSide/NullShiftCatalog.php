<?php

declare(strict_types=1);

namespace Logistics\Carriers\Infrastructure\ReadSide;

use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Capacity\Application\ReadModel\ShiftView;

/**
 * Catálogo de turnos NULO (fail-open) para cuando el contexto capacity todavía no publicó su
 * implementación real de {@see ShiftCatalog}. Devuelve "sin turnos": la validación de programación de
 * viajes tercerizados NO bloquea (comportamiento actual intacto, OLA 2.3).
 *
 * Se liga con `bindIf` en el provider, de modo que la implementación real de capacity (ligada con `bind`)
 * siempre gana cuando está presente. Es el puente mientras el agente de capacity cablea su adapter.
 */
final class NullShiftCatalog implements ShiftCatalog
{
    public function findShift(string $municipalityId, string $scope, string $shiftId): ?ShiftView
    {
        return null;
    }

    public function shiftsFor(string $municipalityId, string $scope): array
    {
        return [];
    }
}
