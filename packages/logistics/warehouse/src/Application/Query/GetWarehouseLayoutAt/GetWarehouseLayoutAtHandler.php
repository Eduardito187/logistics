<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve el layout espacial de un nodo con la ocupación reconstruida a `at` como ReadModel para el visor
 * 3D (time-travel, frente A2). Misma forma que GetWarehouseLayout; cambia solo la ocupación.
 *
 * @implements QueryHandler<GetWarehouseLayoutAt, WarehouseLayoutView>
 */
final readonly class GetWarehouseLayoutAtHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    public function handle(Query $query): WarehouseLayoutView
    {
        assert($query instanceof GetWarehouseLayoutAt);

        return WarehouseLayoutView::fromStore(
            $query->nodeId,
            $this->store->warehouseLayoutAt($query->nodeId, $query->at),
        );
    }
}
