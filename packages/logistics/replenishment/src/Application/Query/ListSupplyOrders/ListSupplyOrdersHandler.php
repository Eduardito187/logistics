<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListSupplyOrders;

use Logistics\Replenishment\Application\ReadModel\SupplyOrderView;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve las órdenes de abastecimiento como proyecciones de lectura, con filtros opcionales.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con los
 * mismos filtros). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListSupplyOrders, list<SupplyOrderView>|Page<SupplyOrderView>>
 */
final readonly class ListSupplyOrdersHandler implements QueryHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
    ) {}

    /**
     * @return list<SupplyOrderView>|Page<SupplyOrderView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListSupplyOrders);

        $views = array_values(array_map(
            static fn (SupplyOrder $order): SupplyOrderView => SupplyOrderView::fromDomain($order),
            $this->orders->filter($query->status, $query->originNodeId, $query->limit, $query->offset),
        ));

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->orders->countFilter($query->status, $query->originNodeId));
    }
}
