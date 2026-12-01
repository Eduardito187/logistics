<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Execution\Application\Command\ResolveDeliveryFailure\ResolveDeliveryFailure;

/**
 * POST /app/deliveries/{shipmentId}/resolve-failure — elige la salida tras una entrega fallida.
 *
 * Lo invoca el chofer (solo sus envíos), supervisor o admin. Resoluciones válidas:
 * RESCHEDULED (requiere target_date), RETRY_TODAY, RETURN_TO_WAREHOUSE.
 */
final class ResolveDeliveryFailureController extends ExecutionController
{
    public function __invoke(Request $request, string $shipmentId): JsonResponse
    {
        $request->validate([
            'resolution' => ['required', 'string', 'in:RESCHEDULED,RETRY_TODAY,RETURN_TO_WAREHOUSE,rescheduled,retry_today,return_to_warehouse'],
            'target_date' => ['nullable', 'string', 'date_format:Y-m-d'],
        ]);

        $this->commandBus->dispatch(new ResolveDeliveryFailure(
            shipmentId: $shipmentId,
            resolution: strtoupper((string) $request->input('resolution')),
            targetDate: $request->input('target_date'),
            resolvedBy: $this->userId($request),
        ));

        return $this->deliveryStateResponse($shipmentId);
    }
}
