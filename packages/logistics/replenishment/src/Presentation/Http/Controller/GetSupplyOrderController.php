<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Query\GetSupplyOrder\GetSupplyOrder;
use Logistics\Replenishment\Application\ReadModel\SupplyOrderView;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Devuelve una orden de abastecimiento por su id (404 si no existe).
 */
final class GetSupplyOrderController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $supplyOrderId): JsonResponse
    {
        return $this->guard(function () use ($supplyOrderId): JsonResponse {
            /** @var SupplyOrderView|null $order */
            $order = $this->queries->ask(new GetSupplyOrder($supplyOrderId));

            if ($order === null) {
                return $this->error('not_found', 'Supply order not found.', 404);
            }

            return $this->data($order->toArray());
        });
    }
}
