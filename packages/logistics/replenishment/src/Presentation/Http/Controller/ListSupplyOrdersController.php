<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Replenishment\Application\Query\ListSupplyOrders\ListSupplyOrders;
use Logistics\Replenishment\Application\ReadModel\SupplyOrderView;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Lista las órdenes de abastecimiento, con filtros opcionales por estado y nodo de origen.
 */
final class ListSupplyOrdersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;
            $originNodeId = $request->query('origin_node_id');
            $originNodeId = is_string($originNodeId) && $originNodeId !== '' ? $originNodeId : null;

            /** @var list<SupplyOrderView> $orders */
            $orders = $this->queries->ask(new ListSupplyOrders(status: $status, originNodeId: $originNodeId));

            $items = array_map(static fn (SupplyOrderView $view): array => $view->toArray(), $orders);

            if (ApiPagination::requested($request)) {
                $page = ApiPagination::paginate($items, $request);

                return $this->data($page['data'], 200, $page['meta']);
            }

            return $this->data($items);
        });
    }
}
