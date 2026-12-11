<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetAutoSlottingPlan;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\SlottingAdvisor;

/**
 * Arma el plan de auto-slotting (AI-001) a partir del layout cacheado del nodo (W-068): lee los bins y la
 * salida de la envolvente y delega el "antes/después" en el {@see SlottingAdvisor} (dominio puro). No es un
 * segundo camino de lectura: reusa `warehouseLayout` como la escena.
 *
 * @implements QueryHandler<GetAutoSlottingPlan, AutoSlottingPlanView>
 */
final readonly class GetAutoSlottingPlanHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
        private SlottingAdvisor $advisor,
    ) {}

    public function handle(Query $query): AutoSlottingPlanView
    {
        assert($query instanceof GetAutoSlottingPlan);

        $data = $this->store->warehouseLayout($query->nodeId);
        $layout = $data['layout'];

        $moves = $this->advisor->suggest(
            $data['bins'],
            $layout !== null ? $layout['exit_x'] : null,
            $layout !== null ? $layout['exit_y'] : null,
            max(1, $query->limit),
        );

        return new AutoSlottingPlanView($query->nodeId, $moves);
    }
}
