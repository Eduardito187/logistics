<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\ListPurchaseOrders;

use Logistics\Procurement\Application\ReadModel\PurchaseOrderView;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve las órdenes de compra como proyecciones de lectura, con filtros opcionales.
 *
 * @implements QueryHandler<ListPurchaseOrders, list<PurchaseOrderView>>
 */
final readonly class ListPurchaseOrdersHandler implements QueryHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
    ) {}

    /**
     * @return list<PurchaseOrderView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListPurchaseOrders);

        $orders = $this->orders->filter($query->status, $query->supplierId);

        return array_map(
            static fn (PurchaseOrder $order): PurchaseOrderView => PurchaseOrderView::fromDomain($order),
            $orders,
        );
    }
}
