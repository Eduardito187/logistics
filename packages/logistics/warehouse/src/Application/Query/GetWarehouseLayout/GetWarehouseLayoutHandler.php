<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseLayout;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve el layout espacial de un nodo (envolvente + bins) como ReadModel para el visor 3D (F11.2).
 *
 * @implements QueryHandler<GetWarehouseLayout, WarehouseLayoutView>
 */
final readonly class GetWarehouseLayoutHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    public function handle(Query $query): WarehouseLayoutView
    {
        assert($query instanceof GetWarehouseLayout);

        return WarehouseLayoutView::fromStore($query->nodeId, $this->store->warehouseLayout($query->nodeId));
    }
}
