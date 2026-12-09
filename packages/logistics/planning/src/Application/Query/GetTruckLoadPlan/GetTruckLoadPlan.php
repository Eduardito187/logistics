<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\Query\GetTruckLoadPlan;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el plan de carga 3D de un camión para un día: cómo acomodar los bultos del plan dentro del cajón de
 * carga del vehículo. Devuelve un TruckLoadPlanView (siempre, aun vacío) o null si el vehículo no existe.
 */
final readonly class GetTruckLoadPlan implements Query
{
    public function __construct(
        public string $vehicleId,
        public string $planDate,
    ) {}
}
