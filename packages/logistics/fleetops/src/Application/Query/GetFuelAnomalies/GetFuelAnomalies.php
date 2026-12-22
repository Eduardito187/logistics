<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Application\Query\GetFuelAnomalies;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide las anomalías de combustible (C4) por regla. Si `vehicleId` es null, barre todos los vehículos; si no,
 * solo ese. `zThreshold`, `minGapHours` y `maxOdometerJumpKm` ajustan la sensibilidad; `sinceDays` acota la
 * ventana de cargas analizadas (null = sin recorte); `limit` acota la lista (las más graves primero). Se
 * sanean en el handler.
 */
final readonly class GetFuelAnomalies implements Query
{
    public function __construct(
        public ?string $vehicleId = null,
        public float $zThreshold = 2.0,
        public float $minGapHours = 2.0,
        public int $maxOdometerJumpKm = 2000,
        public ?int $sinceDays = null,
        public int $limit = 100,
    ) {}
}
