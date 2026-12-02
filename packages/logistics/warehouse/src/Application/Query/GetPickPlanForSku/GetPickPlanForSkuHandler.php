<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetPickPlanForSku;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\PickLocationView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Devuelve el plan de picking de un SKU (ubicaciones con disponible > 0, ordenadas por disponible) como
 * ReadModels. Lo consume 3.2 para armar el worklist y después reservar/confirmar.
 *
 * @implements QueryHandler<GetPickPlanForSku, list<PickLocationView>>
 */
final readonly class GetPickPlanForSkuHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    /**
     * @return list<PickLocationView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetPickPlanForSku);

        $rows = $this->store->pickPlanForSku(
            $query->sku,
            $query->nodeId,
            $query->limit,
            $query->offset,
        );

        return array_map(static fn (array $row): PickLocationView => PickLocationView::fromRow($row), $rows);
    }
}
