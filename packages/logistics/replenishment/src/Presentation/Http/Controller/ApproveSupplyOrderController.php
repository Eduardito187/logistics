<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\ApproveSupplyOrder\ApproveSupplyOrder;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Aprueba una orden de abastecimiento (draft → approved) despachando ApproveSupplyOrder. Emite el evento
 * PIN que shipments consume para crear el envío Transfer.
 */
final class ApproveSupplyOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $supplyOrderId): JsonResponse
    {
        return $this->guard(function () use ($supplyOrderId): JsonResponse {
            $this->commands->dispatch(new ApproveSupplyOrder(supplyOrderId: $supplyOrderId));

            return $this->accepted(['supply_order_id' => $supplyOrderId]);
        });
    }
}
