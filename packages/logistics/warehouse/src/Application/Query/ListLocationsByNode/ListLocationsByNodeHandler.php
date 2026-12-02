<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListLocationsByNode;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\LocationView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve las ubicaciones de un nodo como ReadModels.
 *
 * @implements QueryHandler<ListLocationsByNode, list<LocationView>>
 */
final readonly class ListLocationsByNodeHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<LocationView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListLocationsByNode);

        $rows = $this->store->locationsByNode(
            $query->nodeId,
            $query->activeOnly,
            $query->limit,
            $query->offset,
        );

        return array_map(static fn (array $row): LocationView => LocationView::fromRow($row), $rows);
    }
}
