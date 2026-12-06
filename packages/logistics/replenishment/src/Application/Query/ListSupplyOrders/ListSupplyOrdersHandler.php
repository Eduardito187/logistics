<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListSupplyOrders;

use Logistics\Replenishment\Application\ReadModel\SupplyOrderView;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve las órdenes de abastecimiento como proyecciones de lectura, con filtros opcionales.
 *
 * @implements QueryHandler<ListSupplyOrders, list<SupplyOrderView>>
 */
final readonly class ListSupplyOrdersHandler implements QueryHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
    ) {}

    /**
     * @return list<SupplyOrderView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListSupplyOrders);

        $orders = $this->orders->filter($query->status, $query->originNodeId);

        return array_values(array_map(
            static fn (SupplyOrder $order): SupplyOrderView => SupplyOrderView::fromDomain($order),
            $orders,
        ));
    }
}
