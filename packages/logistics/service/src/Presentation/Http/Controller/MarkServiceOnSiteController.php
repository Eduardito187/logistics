<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Service\Application\Command\MarkServiceOnSite\MarkServiceOnSite;
use Logistics\Service\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * El técnico marca que llegó al sitio (POST /v1/app/service/orders/{serviceOrderId}/on-site). 202 de acuse.
 */
final class MarkServiceOnSiteController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $serviceOrderId): JsonResponse
    {
        return $this->guard(function () use ($serviceOrderId): JsonResponse {
            $this->commands->dispatch(new MarkServiceOnSite(serviceOrderId: $serviceOrderId));

            return $this->accepted(['service_order_id' => $serviceOrderId]);
        });
    }
}
