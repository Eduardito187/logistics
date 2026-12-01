<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Execution\Application\Command\ReorderRouteStops\ReorderRouteStops;
use Logistics\Execution\Application\Query\GetDriverRoute\GetDriverRoute;
use Logistics\Execution\Application\ReadModel\DriverRouteView;

/**
 * POST /app/vehicles/{vehicleId}/route/reorder — el chofer reordena las paradas pendientes/saltadas.
 *
 * Recibe la lista completa de shipment_ids de paradas no-terminales en el nuevo orden elegido.
 * Las paradas terminales conservan su posición. Responde la ruta completa actualizada.
 */
final class ReorderRouteStopsController extends ExecutionController
{
    public function __invoke(Request $request, string $vehicleId): JsonResponse
    {
        $request->validate([
            'shipment_ids' => ['required', 'array', 'min:1'],
            'shipment_ids.*' => ['required', 'string', 'uuid'],
            'occurred_at' => ['required', 'string', 'date'],
        ]);

        $this->commandBus->dispatch(new ReorderRouteStops(
            vehicleId: $vehicleId,
            shipmentIdsInOrder: $request->input('shipment_ids'),
            occurredAt: (string) $request->input('occurred_at'),
        ));

        /** @var DriverRouteView|null $route */
        $route = $this->queryBus->ask(new GetDriverRoute(vehicleId: $vehicleId));

        return new JsonResponse(['data' => $route?->toArray()]);
    }
}
