<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit\MarkSupplyOrderInTransit;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Pone en tránsito una orden de abastecimiento (approved → in_transit).
 */
final class MarkSupplyOrderInTransitController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $supplyOrderId): JsonResponse
    {
        return $this->guard(function () use ($supplyOrderId): JsonResponse {
            $this->commands->dispatch(new MarkSupplyOrderInTransit(supplyOrderId: $supplyOrderId));

            return $this->accepted(['supply_order_id' => $supplyOrderId]);
        });
    }
}
