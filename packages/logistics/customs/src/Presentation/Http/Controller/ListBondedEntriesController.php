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

            /** @var list<BondedEntryView> $entries */
            $entries = $this->queries->ask(new ListBondedEntries(status: $status, bondedNodeId: $bondedNodeId));

            $items = array_map(static fn (BondedEntryView $view): array => $view->toArray(), $entries);

            if (ApiPagination::requested($request)) {
                $page = ApiPagination::paginate($items, $request);

                return $this->data($page['data'], 200, $page['meta']);
            }

            return $this->data($items);
        });
    }
}
