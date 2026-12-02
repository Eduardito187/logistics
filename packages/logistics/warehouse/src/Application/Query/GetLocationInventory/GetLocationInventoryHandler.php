<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationInventory;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\LocationInventoryView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve el inventario de una ubicación (SKUs + cantidad) como ReadModels.
 *
 * @implements QueryHandler<GetLocationInventory, list<LocationInventoryView>>
 */
final readonly class GetLocationInventoryHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<LocationInventoryView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetLocationInventory);

        $rows = $this->store->inventoryByLocation($query->locationId);

        return array_map(static fn (array $row): LocationInventoryView => LocationInventoryView::fromRow($row), $rows);
    }
}
