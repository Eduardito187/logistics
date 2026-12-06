<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived\MarkSupplyOrderReceived;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Marca recibida en destino una orden de abastecimiento (in_transit → received).
 */
final class MarkSupplyOrderReceivedController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $supplyOrderId): JsonResponse
    {
        return $this->guard(function () use ($supplyOrderId): JsonResponse {
            $this->commands->dispatch(new MarkSupplyOrderReceived(supplyOrderId: $supplyOrderId));

            return $this->accepted(['supply_order_id' => $supplyOrderId]);
        });
    }
}
