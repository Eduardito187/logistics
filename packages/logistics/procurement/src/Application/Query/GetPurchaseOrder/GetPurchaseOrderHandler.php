<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\GetPurchaseOrder;

use Logistics\Procurement\Application\ReadModel\PurchaseOrderView;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una orden de compra por su id, o null si no existe.
 *
 * @implements QueryHandler<GetPurchaseOrder, PurchaseOrderView|null>
 */
final readonly class GetPurchaseOrderHandler implements QueryHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
    ) {}

    public function handle(Query $query): ?PurchaseOrderView
    {
        assert($query instanceof GetPurchaseOrder);

        $order = $this->orders->findById(PurchaseOrderId::fromString($query->purchaseOrderId));

        return $order !== null ? PurchaseOrderView::fromDomain($order) : null;
    }
}
