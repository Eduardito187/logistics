<?php

declare(strict_types=1);

namespace Logistics\Capacity\Application\Query\ListServiceShifts;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide los turnos de servicio configurados para un municipio en un ámbito (delivery|carrier).
 */
final readonly class ListServiceShiftsQuery implements Query
{
    public function __construct(
        public string $municipalityId,
        public string $scope,
    ) {}
}
