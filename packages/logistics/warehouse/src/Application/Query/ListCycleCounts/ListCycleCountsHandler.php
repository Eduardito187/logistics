<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListCycleCounts;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\CycleCountView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve el historial de conteos cíclicos como ReadModels.
 *
 * @implements QueryHandler<ListCycleCounts, list<CycleCountView>>
 */
final readonly class ListCycleCountsHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<CycleCountView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListCycleCounts);

        $rows = $this->store->cycleCounts($query->nodeId, $query->sku, $query->limit, $query->offset);

        return array_map(static fn (array $row): CycleCountView => CycleCountView::fromRow($row), $rows);
    }
}
