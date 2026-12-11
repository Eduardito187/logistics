<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayout;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAt;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;

/**
 * GET /app/warehouse/layout?node_id=...[&at=...] — layout espacial de UN nodo (envolvente + bins) (W-056).
 *
 * `node_id` es OBLIGATORIO a propósito: el layout es pesado (todos los bins de un nodo), así que se acota a
 * un nodo por llamada. Con `at` (marca ISO8601) la ocupación se reconstruye a ese instante (time-travel del
 * gemelo 3D); la geometría es siempre la vigente. Alcance por nodo (W-058).
 */
final class GetWarehouseLayoutController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string, at?: string|null} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
            'at' => ['sometimes', 'nullable', 'date'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        $at = isset($data['at']) && trim((string) $data['at']) !== '' ? trim((string) $data['at']) : null;

        /** @var WarehouseLayoutView $view */
        $view = $at !== null
            ? $this->queryBus->ask(new GetWarehouseLayoutAt($data['node_id'], $at))
            : $this->queryBus->ask(new GetWarehouseLayout($data['node_id']));

        return new JsonResponse(['data' => $view->toArray()], 200);
    }
}
