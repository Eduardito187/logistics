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
use Logistics\Shared\Application\ReadModel\Page;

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

            // Paginación opt-in (E-02): si el cliente la pide, el recorte baja a SQL (LIMIT/OFFSET + COUNT);
            // si no, se devuelve la colección completa sin `meta` (contrato histórico).
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListPurchaseOrders(
                status: $status,
                supplierId: $supplierId,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (PurchaseOrderView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<PurchaseOrderView> $result */
            $items = array_map(static fn (PurchaseOrderView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
