<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\PhysicalOnHandView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve la existencia física por SKU de un nodo como ReadModels (incluye el disponible derivado).
 *
 * @implements QueryHandler<ListPhysicalOnHandByNode, list<PhysicalOnHandView>>
 */
final readonly class ListPhysicalOnHandByNodeHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<PhysicalOnHandView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListPhysicalOnHandByNode);

        $rows = $this->store->physicalOnHandByNode($query->nodeId, $query->limit, $query->afterSku);

        return array_map(static fn (array $row): PhysicalOnHandView => PhysicalOnHandView::fromRow($row), $rows);
    }
}
