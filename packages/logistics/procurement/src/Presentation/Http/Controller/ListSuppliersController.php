<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Procurement\Application\Query\ListSuppliers\ListSuppliers;
use Logistics\Procurement\Application\ReadModel\SupplierView;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista los proveedores como proyecciones de lectura, con filtro opcional por estado.
 */
final class ListSuppliersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;

            // Paginación opt-in (E-02): si el cliente la pide, el recorte baja a SQL (LIMIT/OFFSET + COUNT);
            // si no, se devuelve la colección completa sin `meta` (contrato histórico).
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListSuppliers(
                status: $status,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (SupplierView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<SupplierView> $result */
            $items = array_map(static fn (SupplierView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
