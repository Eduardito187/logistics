<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Replenishment\Application\Query\ListCollectionOrders\ListCollectionOrders;
use Logistics\Replenishment\Application\ReadModel\CollectionOrderView;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Lista las órdenes de recojo multi-origen, con filtros opcionales por estado y nodo de consolidación.
 */
final class ListCollectionOrdersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;
            $consolidationNodeId = $request->query('consolidation_node_id');
            $consolidationNodeId = is_string($consolidationNodeId) && $consolidationNodeId !== '' ? $consolidationNodeId : null;

            /** @var list<CollectionOrderView> $orders */
            $orders = $this->queries->ask(new ListCollectionOrders(
                status: $status,
                consolidationNodeId: $consolidationNodeId,
            ));

            $items = array_map(static fn (CollectionOrderView $view): array => $view->toArray(), $orders);

            if (ApiPagination::requested($request)) {
                $page = ApiPagination::paginate($items, $request);

                return $this->data($page['data'], 200, $page['meta']);
            }

            return $this->data($items);
        });
    }
}
