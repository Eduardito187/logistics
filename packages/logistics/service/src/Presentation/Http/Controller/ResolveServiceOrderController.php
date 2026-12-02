<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrder;
use Logistics\Service\Presentation\Http\ApiController;
use Logistics\Service\Presentation\Http\Request\ResolveServiceOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * El técnico resuelve la visita con evidencia (POST /v1/app/service/orders/{serviceOrderId}/resolve). La
 * foto es obligatoria (la prueba del servicio); el checklist técnico es opcional. 202 de acuse.
 */
final class ResolveServiceOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(ResolveServiceOrderRequest $request, string $serviceOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $serviceOrderId): JsonResponse {
            /** @var list<string> $photoUrls */
            $photoUrls = array_values($request->validated('photo_urls'));

            /** @var list<array{label: string, passed: bool, note?: string|null}> $checklist */
            $checklist = array_values($request->validated('checklist') ?? []);

            $this->commands->dispatch(new ResolveServiceOrder(
                serviceOrderId: $serviceOrderId,
                photoUrls: $photoUrls,
                checklist: $checklist,
            ));

            return $this->accepted(['service_order_id' => $serviceOrderId]);
        });
    }
}
