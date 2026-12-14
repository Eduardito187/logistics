<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\ListPurchaseOrders;

use Logistics\Procurement\Application\ReadModel\PurchaseOrderView;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve las órdenes de compra como proyecciones de lectura, con filtros opcionales.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con los
 * mismos filtros). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListPurchaseOrders, list<PurchaseOrderView>|Page<PurchaseOrderView>>
 */
final readonly class ListPurchaseOrdersHandler implements QueryHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
    ) {}

    /**
     * @return list<PurchaseOrderView>|Page<PurchaseOrderView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListPurchaseOrders);

        $views = array_map(
            static fn (PurchaseOrder $order): PurchaseOrderView => PurchaseOrderView::fromDomain($order),
            $this->orders->filter($query->status, $query->supplierId, $query->limit, $query->offset),
        );

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->orders->countFilter($query->status, $query->supplierId));
    }
}
