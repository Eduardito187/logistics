<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted\MarkCollectionOrderCompleted;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Completa una orden de recojo (dispatched → completed).
 */
final class MarkCollectionOrderCompletedController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $collectionOrderId): JsonResponse
    {
        return $this->guard(function () use ($collectionOrderId): JsonResponse {
            $this->commands->dispatch(new MarkCollectionOrderCompleted(collectionOrderId: $collectionOrderId));

            return $this->accepted(['collection_order_id' => $collectionOrderId]);
        });
    }
}
