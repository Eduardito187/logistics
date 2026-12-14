<?php

declare(strict_types=1);

namespace Logistics\Sellers\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Sellers\Application\Query\ListSellers\ListSellers;
use Logistics\Sellers\Application\ReadModel\SellerView;
use Logistics\Sellers\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista los sellers como proyecciones de lectura, con filtro opcional por estado (consulta ListSellers).
 */
final class ListSellersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;

            // Paginación opcional y aditiva (E-02): solo si el cliente la pide, el recorte baja a SQL
            // (LIMIT/OFFSET + COUNT); si no, se devuelve la colección completa sin `meta`.
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListSellers(
                status: $status,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (SellerView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<SellerView> $result */
            $items = array_map(static fn (SellerView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
