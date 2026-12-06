<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\GetCollectionOrder;

use Logistics\Replenishment\Application\ReadModel\CollectionOrderView;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una orden de recojo por su id, o null si no existe.
 *
 * @implements QueryHandler<GetCollectionOrder, CollectionOrderView|null>
 */
final readonly class GetCollectionOrderHandler implements QueryHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
    ) {}

    public function handle(Query $query): ?CollectionOrderView
    {
        assert($query instanceof GetCollectionOrder);

        $order = $this->orders->findById(CollectionOrderId::fromString($query->collectionOrderId));

        return $order !== null ? CollectionOrderView::fromDomain($order) : null;
    }
}
