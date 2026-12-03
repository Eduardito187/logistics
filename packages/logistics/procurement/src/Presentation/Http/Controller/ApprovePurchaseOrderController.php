<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\ApprovePurchaseOrder\ApprovePurchaseOrder;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Aprueba una orden de compra despachando ApprovePurchaseOrder al bus CQRS.
 */
final class ApprovePurchaseOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $purchaseOrderId): JsonResponse
    {
        return $this->guard(function () use ($purchaseOrderId): JsonResponse {
            $this->commands->dispatch(new ApprovePurchaseOrder($purchaseOrderId));

            return $this->accepted(['purchase_order_id' => $purchaseOrderId]);
        });
    }
}
