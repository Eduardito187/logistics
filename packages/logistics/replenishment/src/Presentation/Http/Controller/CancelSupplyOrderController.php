<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\CancelSupplyOrder\CancelSupplyOrder;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\CancelSupplyOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Anula una orden de abastecimiento (draft|approved → cancelled) despachando CancelSupplyOrder.
 */
final class CancelSupplyOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(CancelSupplyOrderRequest $request, string $supplyOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $supplyOrderId): JsonResponse {
            $this->commands->dispatch(new CancelSupplyOrder(
                supplyOrderId: $supplyOrderId,
                reason: $request->string('reason')->toString(),
            ));

            return $this->accepted(['supply_order_id' => $supplyOrderId]);
        });
    }
}
