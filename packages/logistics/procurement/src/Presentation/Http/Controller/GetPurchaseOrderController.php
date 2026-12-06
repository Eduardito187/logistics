<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Query\GetPurchaseOrder\GetPurchaseOrder;
use Logistics\Procurement\Application\ReadModel\PurchaseOrderView;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Devuelve una orden de compra por su id (404 si no existe).
 */
final class GetPurchaseOrderController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $purchaseOrderId): JsonResponse
    {
        return $this->guard(function () use ($purchaseOrderId): JsonResponse {
            /** @var PurchaseOrderView|null $order */
            $order = $this->queries->ask(new GetPurchaseOrder($purchaseOrderId));

            if ($order === null) {
                return $this->error('not_found', 'Purchase order not found.', 404);
            }

            return $this->data($order->toArray());
        });
    }
}
