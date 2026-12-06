<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\GetSupplyOrder;

use Logistics\Replenishment\Application\ReadModel\SupplyOrderView;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una orden de abastecimiento por su id, o null si no existe.
 *
 * @implements QueryHandler<GetSupplyOrder, SupplyOrderView|null>
 */
final readonly class GetSupplyOrderHandler implements QueryHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
    ) {}

    public function handle(Query $query): ?SupplyOrderView
    {
        assert($query instanceof GetSupplyOrder);

        $order = $this->orders->findById(SupplyOrderId::fromString($query->supplyOrderId));

        return $order !== null ? SupplyOrderView::fromDomain($order) : null;
    }
}
