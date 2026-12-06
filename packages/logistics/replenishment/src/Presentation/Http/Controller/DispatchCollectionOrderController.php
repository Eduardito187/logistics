<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\DispatchCollectionOrder\DispatchCollectionOrder;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\DispatchCollectionOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Despacha una orden de recojo (draft → dispatched): asigna vehículo y fecha. Emite el evento PIN que
 * execution consume para armar la ruta de recojo multi-origen.
 */
final class DispatchCollectionOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(DispatchCollectionOrderRequest $request, string $collectionOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $collectionOrderId): JsonResponse {
            $this->commands->dispatch(new DispatchCollectionOrder(
                collectionOrderId: $collectionOrderId,
                vehicleId: $request->string('vehicle_id')->toString(),
                date: $request->string('date')->toString(),
            ));

            return $this->accepted(['collection_order_id' => $collectionOrderId]);
        });
    }
}
