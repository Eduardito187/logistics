<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationsForSku;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve las ubicaciones donde está un SKU (con su cantidad) como ReadModels. Base de 3.2 (picking).
 *
 * Con `paginate` baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el mismo filtro).
 * Sin `paginate`, devuelve la lista recortada por limit/offset, por compatibilidad (picking / lector interno).
 *
 * @implements QueryHandler<GetLocationsForSku, list<SkuLocationView>|Page<SkuLocationView>>
 */
final readonly class GetLocationsForSkuHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<SkuLocationView>|Page<SkuLocationView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof GetLocationsForSku);

        $rows = $this->store->locationsForSku(
            $query->sku,
            $query->nodeId,
            $query->withStockOnly,
            $query->limit,
            $query->offset,
        );

        $views = array_map(static fn (array $row): SkuLocationView => SkuLocationView::fromRow($row), $rows);

        if (!$query->paginate) {
            return $views;
        }

        return new Page($views, $this->store->countLocationsForSku(
            $query->sku,
            $query->nodeId,
            $query->withStockOnly,
        ));
    }
}
