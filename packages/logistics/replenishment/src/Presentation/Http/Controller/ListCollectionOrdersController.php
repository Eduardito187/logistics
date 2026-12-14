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
use Logistics\Shared\Application\ReadModel\Page;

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

            // Paginación opt-in (E-02): si el cliente la pide, el recorte baja a SQL (LIMIT/OFFSET + COUNT);
            // si no, se devuelve la colección completa sin `meta` (contrato histórico).
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListCollectionOrders(
                status: $status,
                consolidationNodeId: $consolidationNodeId,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (CollectionOrderView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<CollectionOrderView> $result */
            $items = array_map(static fn (CollectionOrderView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
