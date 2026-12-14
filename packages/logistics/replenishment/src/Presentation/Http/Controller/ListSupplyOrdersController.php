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
use Logistics\Shared\Application\ReadModel\Page;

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

            // Paginación opt-in (E-02): si el cliente la pide, el recorte baja a SQL (LIMIT/OFFSET + COUNT);
            // si no, se devuelve la colección completa sin `meta` (contrato histórico).
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListSupplyOrders(
                status: $status,
                originNodeId: $originNodeId,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (SupplyOrderView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<SupplyOrderView> $result */
            $items = array_map(static fn (SupplyOrderView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
