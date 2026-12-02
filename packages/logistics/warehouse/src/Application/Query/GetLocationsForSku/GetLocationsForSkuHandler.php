<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationsForSku;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve las ubicaciones donde está un SKU (con su cantidad) como ReadModels. Base de 3.2 (picking).
 *
 * @implements QueryHandler<GetLocationsForSku, list<SkuLocationView>>
 */
final readonly class GetLocationsForSkuHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<SkuLocationView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetLocationsForSku);

        $rows = $this->store->locationsForSku(
            $query->sku,
            $query->nodeId,
            $query->withStockOnly,
            $query->limit,
            $query->offset,
        );

        return array_map(static fn (array $row): SkuLocationView => SkuLocationView::fromRow($row), $rows);
    }
}
