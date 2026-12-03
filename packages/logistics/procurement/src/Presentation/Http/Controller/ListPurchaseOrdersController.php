<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Procurement\Application\Query\ListPurchaseOrders\ListPurchaseOrders;
use Logistics\Procurement\Application\ReadModel\PurchaseOrderView;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Lista las órdenes de compra, con filtros opcionales por estado y proveedor.
 */
final class ListPurchaseOrdersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;
            $supplierId = $request->query('supplier_id');
            $supplierId = is_string($supplierId) && $supplierId !== '' ? $supplierId : null;

            /** @var list<PurchaseOrderView> $orders */
            $orders = $this->queries->ask(new ListPurchaseOrders(status: $status, supplierId: $supplierId));

            $items = array_map(static fn (PurchaseOrderView $view): array => $view->toArray(), $orders);

            if (ApiPagination::requested($request)) {
                $page = ApiPagination::paginate($items, $request);

                return $this->data($page['data'], 200, $page['meta']);
            }

            return $this->data($items);
        });
    }
}
