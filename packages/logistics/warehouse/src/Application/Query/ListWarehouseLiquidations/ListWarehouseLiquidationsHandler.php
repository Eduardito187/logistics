<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListWarehouseLiquidations;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationView;
use Logistics\Warehouse\Domain\Contract\LiquidationQueryStore;

/**
 * Devuelve las liquidaciones de bodega como ReadModels.
 *
 * @implements QueryHandler<ListWarehouseLiquidations, list<WarehouseLiquidationView>>
 */
final readonly class ListWarehouseLiquidationsHandler implements QueryHandler
{
    public function __construct(
        private LiquidationQueryStore $store,
    ) {}

    /**
     * @return list<WarehouseLiquidationView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListWarehouseLiquidations);

        $rows = $this->store->liquidations($query->nodeId, $query->limit, $query->offset);

        return array_map(static fn (array $row): WarehouseLiquidationView => WarehouseLiquidationView::fromRow($row), $rows);
    }
}
