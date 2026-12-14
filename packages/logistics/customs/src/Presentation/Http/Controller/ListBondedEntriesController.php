<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Customs\Application\Query\ListBondedEntries\ListBondedEntries;
use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista las entradas en depósito transitorio, con filtros opcionales por estado y nodo de depósito.
 */
final class ListBondedEntriesController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;
            $bondedNodeId = $request->query('bonded_node_id');
            $bondedNodeId = is_string($bondedNodeId) && $bondedNodeId !== '' ? $bondedNodeId : null;

            // Paginación opt-in (E-02): si el cliente la pide, el recorte baja a SQL (LIMIT/OFFSET + COUNT);
            // si no, se devuelve la colección completa sin `meta` (contrato histórico).
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListBondedEntries(
                status: $status,
                bondedNodeId: $bondedNodeId,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (BondedEntryView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<BondedEntryView> $result */
            $items = array_map(static fn (BondedEntryView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
