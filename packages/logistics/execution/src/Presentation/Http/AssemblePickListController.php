<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Execution\Application\Command\AssemblePickTask\AssemblePickTask;
use Logistics\Execution\Application\Query\GetPickWorklist\GetPickWorklist;
use Logistics\Execution\Application\ReadModel\PickWorklistView;

/**
 * POST /app/picking/{shipmentId} — arma (o reusa) la lista de picking de un envío y devuelve la worklist:
 * qué bultos recoger, de qué ubicación y el saldo. Puerta app, rol preparador (oficina incluida).
 *
 * El nodo del picking se toma del usuario (su almacén) si lo tiene; si no, el WMS busca en cualquier nodo con
 * stock. Idempotente: rearmar no duplica la lista.
 */
final class AssemblePickListController extends ExecutionController
{
    public function __invoke(Request $request, string $shipmentId): JsonResponse
    {
        $this->commandBus->dispatch(new AssemblePickTask(
            shipmentId: $shipmentId,
            nodeId: $this->userNodeId($request),
            occurredAt: now()->format(DATE_ATOM),
        ));

        /** @var PickWorklistView|null $view */
        $view = $this->queryBus->ask(new GetPickWorklist($shipmentId));

        return new JsonResponse(['data' => $view?->toArray()], 201);
    }

    private function userNodeId(Request $request): ?string
    {
        $user = $request->user();
        if ($user instanceof User && is_string($user->node_id) && trim($user->node_id) !== '') {
            return trim($user->node_id);
        }

        return null;
    }
}
