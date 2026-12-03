<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\ClosePurchaseOrder\ClosePurchaseOrder;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Cierra una orden de compra despachando ClosePurchaseOrder al bus CQRS.
 */
final class ClosePurchaseOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $purchaseOrderId): JsonResponse
    {
        return $this->guard(function () use ($purchaseOrderId): JsonResponse {
            $this->commands->dispatch(new ClosePurchaseOrder($purchaseOrderId));

            return $this->accepted(['purchase_order_id' => $purchaseOrderId]);
        });
    }
}
