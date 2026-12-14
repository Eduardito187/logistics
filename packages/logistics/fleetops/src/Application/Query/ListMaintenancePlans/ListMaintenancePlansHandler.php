<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Application\Query\ListMaintenancePlans;

use Logistics\FleetOps\Application\ReadModel\MaintenancePlanView;
use Logistics\FleetOps\Domain\Contract\MaintenancePlanRepository;
use Logistics\FleetOps\Domain\Model\MaintenancePlan;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve los planes de mantenimiento como proyecciones de lectura. Con vehículo, solo los suyos.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListMaintenancePlans, list<MaintenancePlanView>|Page<MaintenancePlanView>>
 */
final readonly class ListMaintenancePlansHandler implements QueryHandler
{
    public function __construct(
        private MaintenancePlanRepository $plans,
    ) {}

    /**
     * @return list<MaintenancePlanView>|Page<MaintenancePlanView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListMaintenancePlans);

        if ($query->limit === null) {
            // Camino histórico (colección completa, sin recorte).
            $plans = $query->vehicleId !== null
                ? $this->plans->forVehicle($query->vehicleId)
                : $this->plans->all();

            return array_map(
                static fn (MaintenancePlan $plan): MaintenancePlanView => MaintenancePlanView::fromDomain($plan),
                $plans,
            );
        }

        $views = array_map(
            static fn (MaintenancePlan $plan): MaintenancePlanView => MaintenancePlanView::fromDomain($plan),
            $this->plans->filter($query->vehicleId, $query->limit, $query->offset),
        );

        return new Page($views, $this->plans->countFilter($query->vehicleId));
    }
}
