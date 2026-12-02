<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Logistics\Execution\Application\Query\GetPickWorklist\GetPickWorklist;
use Logistics\Execution\Application\ReadModel\PickWorklistView;

/**
 * GET /app/picking/{shipmentId} — devuelve la lista de picking de un envío (worklist con ubicaciones y
 * saldo). `data: null` si todavía no se armó (el preparador la arma con POST). Puerta app, rol preparador.
 */
final class GetPickWorklistController extends ExecutionController
{
    public function __invoke(string $shipmentId): JsonResponse
    {
        /** @var PickWorklistView|null $view */
        $view = $this->queryBus->ask(new GetPickWorklist($shipmentId));

        return new JsonResponse(['data' => $view?->toArray()]);
    }
}
