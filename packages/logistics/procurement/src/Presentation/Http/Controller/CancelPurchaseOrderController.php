<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\CancelPurchaseOrder\CancelPurchaseOrder;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Cancela una orden de compra despachando CancelPurchaseOrder al bus CQRS.
 */
final class CancelPurchaseOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $purchaseOrderId): JsonResponse
    {
        return $this->guard(function () use ($purchaseOrderId): JsonResponse {
            $this->commands->dispatch(new CancelPurchaseOrder($purchaseOrderId));

            return $this->accepted(['purchase_order_id' => $purchaseOrderId]);
        });
    }
}
