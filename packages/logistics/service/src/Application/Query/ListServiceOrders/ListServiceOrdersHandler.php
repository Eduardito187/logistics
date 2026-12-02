<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Query\ListServiceOrders;

use Logistics\Service\Application\ReadModel\ServiceOrderView;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista órdenes de servicio con los filtros dados, como ReadModels.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total). Sin `limit`,
 * devuelve la lista (tope sano del repositorio), por compatibilidad.
 *
 * @implements QueryHandler<ListServiceOrders, list<ServiceOrderView>|Page<ServiceOrderView>>
 */
final readonly class ListServiceOrdersHandler implements QueryHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
    ) {}

    /**
     * @return list<ServiceOrderView>|Page<ServiceOrderView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListServiceOrders);

        $views = array_map(
            static fn (ServiceOrder $order): ServiceOrderView => ServiceOrderView::fromDomain($order),
            $this->orders->listBy($query->technicianId, $query->scheduledDate, $query->status, $query->limit, $query->offset),
        );

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->orders->countBy($query->technicianId, $query->scheduledDate, $query->status));
    }
}
