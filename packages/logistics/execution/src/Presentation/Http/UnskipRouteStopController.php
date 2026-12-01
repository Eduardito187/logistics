<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Execution\Application\Command\UnskipRouteStop\UnskipRouteStop;
use Logistics\Execution\Application\Query\GetRouteStop\GetRouteStop;
use Logistics\Execution\Application\ReadModel\RouteStopView;

/**
 * POST /app/deliveries/{shipmentId}/unskip — el chofer retoma una parada que había saltado.
 *
 * La parada vuelve a Pending y pasa a ser atendible. Idempotente: si ya estaba pendiente, no-op.
 */
final class UnskipRouteStopController extends ExecutionController
{
    public function __invoke(Request $request, string $shipmentId): JsonResponse
    {
        $request->validate([
            'occurred_at' => ['required', 'string', 'date'],
        ]);

        $this->commandBus->dispatch(new UnskipRouteStop(
            shipmentId: $shipmentId,
            occurredAt: (string) $request->input('occurred_at'),
        ));

        /** @var RouteStopView|null $stop */
        $stop = $this->queryBus->ask(new GetRouteStop($shipmentId));

        return new JsonResponse(['data' => $stop?->toArray()]);
    }
}
