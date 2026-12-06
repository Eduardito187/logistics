<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Query\GetCollectionOrder\GetCollectionOrder;
use Logistics\Replenishment\Application\ReadModel\CollectionOrderView;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Devuelve una orden de recojo multi-origen por su id (404 si no existe).
 */
final class GetCollectionOrderController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $collectionOrderId): JsonResponse
    {
        return $this->guard(function () use ($collectionOrderId): JsonResponse {
            /** @var CollectionOrderView|null $order */
            $order = $this->queries->ask(new GetCollectionOrder($collectionOrderId));

            if ($order === null) {
                return $this->error('not_found', 'Collection order not found.', 404);
            }

            return $this->data($order->toArray());
        });
    }
}
