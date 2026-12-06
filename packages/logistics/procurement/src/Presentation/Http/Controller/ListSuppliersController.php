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

            /** @var list<SupplierView> $suppliers */
            $suppliers = $this->queries->ask(new ListSuppliers(status: $status));

            $items = array_map(static fn (SupplierView $view): array => $view->toArray(), $suppliers);

            if (ApiPagination::requested($request)) {
                $page = ApiPagination::paginate($items, $request);

                return $this->data($page['data'], 200, $page['meta']);
            }

            return $this->data($items);
        });
    }
}
