<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\Query\GetTruckLoadPlan;

use Logistics\Planning\Application\Contract\TruckLoadDataProvider;
use Logistics\Planning\Application\ReadModel\TruckLoadPlanView;
use Logistics\Planning\Domain\Exception\PlanningException;
use Logistics\Planning\Domain\Service\TruckLoadPlanner;
use Logistics\Planning\Domain\ValueObject\PlanDate;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Resuelve el plan de carga 3D de un camión para un día: lee la foto del cajón y los bultos del plan
 * (puerto TruckLoadDataProvider) y corre el planificador de carga (dominio puro) para ubicar cada caja.
 *
 * Devuelve null solo si el vehículo no existe; si existe pero no hay plan ese día, devuelve una vista
 * válida con el cajón y sin cajas. La fecha se normaliza con PlanDate (valida el formato).
 *
 * @implements QueryHandler<GetTruckLoadPlan, ?TruckLoadPlanView>
 */
final readonly class GetTruckLoadPlanHandler implements QueryHandler
{
    public function __construct(
        private TruckLoadDataProvider $data,
        private TruckLoadPlanner $planner,
    ) {}

    public function handle(Query $query): ?TruckLoadPlanView
    {
        if (!$query instanceof GetTruckLoadPlan) {
            throw PlanningException::because('GetTruckLoadPlanHandler solo maneja GetTruckLoadPlan');
        }

        // Normaliza/valida la fecha del plan (Y-m-d). Un formato inválido no debe tumbar la página.
        $planDate = PlanDate::fromString($query->planDate)->toString();

        $data = $this->data->forVehicleAndDate(trim($query->vehicleId), $planDate);
        if ($data === null) {
            return null;
        }

        $plan = $this->planner->plan(
            $data->cargoLengthCm,
            $data->cargoWidthCm,
            $data->cargoHeightCm,
            $data->items,
        );

        return TruckLoadPlanView::from($data, $plan);
    }
}
