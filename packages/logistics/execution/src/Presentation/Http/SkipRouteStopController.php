<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Execution\Application\Command\SkipRouteStop\SkipRouteStop;
use Logistics\Execution\Application\Query\GetRouteStop\GetRouteStop;
use Logistics\Execution\Application\ReadModel\RouteStopView;

/**
 * POST /app/deliveries/{shipmentId}/skip — el chofer salta una parada (vuelve más tarde).
 *
 * La parada pasa a Skipped sin fallarla ni cerrarla; sigue retomable o reprogramable. Idempotente:
 * si ya estaba saltada, no-op. Responde la parada con su estado actualizado.
 */
final class SkipRouteStopController extends ExecutionController
{
    public function __invoke(Request $request, string $shipmentId): JsonResponse
    {
        $request->validate([
            'occurred_at' => ['required', 'string', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->commandBus->dispatch(new SkipRouteStop(
            shipmentId: $shipmentId,
            occurredAt: (string) $request->input('occurred_at'),
            reason: $request->input('reason'),
        ));

        /** @var RouteStopView|null $stop */
        $stop = $this->queryBus->ask(new GetRouteStop($shipmentId));

        return new JsonResponse(['data' => $stop?->toArray()]);
    }
}
