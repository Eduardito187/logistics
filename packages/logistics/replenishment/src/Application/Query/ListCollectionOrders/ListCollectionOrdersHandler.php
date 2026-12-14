<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListCollectionOrders;

use Logistics\Replenishment\Application\ReadModel\CollectionOrderView;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve las órdenes de recojo como proyecciones de lectura, con filtros opcionales.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con los
 * mismos filtros). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListCollectionOrders, list<CollectionOrderView>|Page<CollectionOrderView>>
 */
final readonly class ListCollectionOrdersHandler implements QueryHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
    ) {}

    /**
     * @return list<CollectionOrderView>|Page<CollectionOrderView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListCollectionOrders);

        $views = array_values(array_map(
            static fn (CollectionOrder $order): CollectionOrderView => CollectionOrderView::fromDomain($order),
            $this->orders->filter($query->status, $query->consolidationNodeId, $query->limit, $query->offset),
        ));

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->orders->countFilter($query->status, $query->consolidationNodeId));
    }
}
