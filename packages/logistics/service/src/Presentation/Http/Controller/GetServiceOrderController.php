<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Service\Application\Query\GetServiceOrder\GetServiceOrder;
use Logistics\Service\Application\ReadModel\ServiceOrderView;
use Logistics\Service\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Detalle de una orden de servicio (GET /v1/app/service/orders/{serviceOrderId}), o 404 si no existe.
 */
final class GetServiceOrderController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $serviceOrderId): JsonResponse
    {
        return $this->guard(function () use ($serviceOrderId): JsonResponse {
            /** @var ServiceOrderView|null $order */
            $order = $this->queries->ask(new GetServiceOrder(serviceOrderId: $serviceOrderId));

            if ($order === null) {
                return $this->error('not_found', 'Service order not found.', 404);
            }

            return $this->data($order->toArray());
        });
    }
}
