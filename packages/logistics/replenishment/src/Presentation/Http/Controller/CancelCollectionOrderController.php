<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\CancelCollectionOrder\CancelCollectionOrder;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\CancelCollectionOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Anula una orden de recojo (draft|dispatched → cancelled) despachando CancelCollectionOrder.
 */
final class CancelCollectionOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(CancelCollectionOrderRequest $request, string $collectionOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $collectionOrderId): JsonResponse {
            $this->commands->dispatch(new CancelCollectionOrder(
                collectionOrderId: $collectionOrderId,
                reason: $request->string('reason')->toString(),
            ));

            return $this->accepted(['collection_order_id' => $collectionOrderId]);
        });
    }
}
