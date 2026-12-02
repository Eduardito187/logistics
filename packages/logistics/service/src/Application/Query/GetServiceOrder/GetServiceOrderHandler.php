<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Query\GetServiceOrder;

use Logistics\Service\Application\ReadModel\ServiceOrderView;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una orden de servicio por su id, o null si no existe.
 *
 * @implements QueryHandler<GetServiceOrder, ServiceOrderView|null>
 */
final readonly class GetServiceOrderHandler implements QueryHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
    ) {}

    public function handle(Query $query): ?ServiceOrderView
    {
        assert($query instanceof GetServiceOrder);

        $order = $this->orders->findById(ServiceOrderId::fromString($query->serviceOrderId));

        return $order !== null ? ServiceOrderView::fromDomain($order) : null;
    }
}
