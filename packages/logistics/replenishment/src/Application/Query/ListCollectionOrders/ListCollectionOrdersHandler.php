<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListCollectionOrders;

use Logistics\Replenishment\Application\ReadModel\CollectionOrderView;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve las órdenes de recojo como proyecciones de lectura, con filtros opcionales.
 *
 * @implements QueryHandler<ListCollectionOrders, list<CollectionOrderView>>
 */
final readonly class ListCollectionOrdersHandler implements QueryHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
    ) {}

    /**
     * @return list<CollectionOrderView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListCollectionOrders);

        $orders = $this->orders->filter($query->status, $query->consolidationNodeId);

        return array_values(array_map(
            static fn (CollectionOrder $order): CollectionOrderView => CollectionOrderView::fromDomain($order),
            $orders,
        ));
    }
}
