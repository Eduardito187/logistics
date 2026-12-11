<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\GetWarehouseAnomalies\GetWarehouseAnomalies;
use Logistics\Warehouse\Application\Query\GetWarehouseAnomalies\WarehouseAnomaliesView;

/**
 * GET /app/warehouse/ai/anomalies — ANOMALÍAS de un nodo (AI-002): lista plana (las más graves primero)
 * para resaltar cada bin en el gemelo 3D / mapa y mostrar el motivo en lenguaje natural. Determinista, por
 * regla sobre las métricas del layout (sin ML).
 *
 * Parámetros:
 *  - `node_id`     (obligatorio): el nodo. Alcance por nodo W-058.
 *  - `z_threshold` : sensibilidad de la desviación estándar (por defecto 2.0). El handler lo sanea.
 *  - `stale_days`  : días sin movimiento para marcar stock dormido (por defecto 180).
 *  - `limit`       : tope de la lista (por defecto 50).
 */
final class GetWarehouseAnomaliesController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string, z_threshold?: numeric-string|float|null, stale_days?: int|null, limit?: int|null} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
            'z_threshold' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10'],
            'stale_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        /** @var WarehouseAnomaliesView $view */
        $view = $this->queryBus->ask(new GetWarehouseAnomalies(
            $data['node_id'],
            isset($data['z_threshold']) ? (float) $data['z_threshold'] : 2.0,
            isset($data['stale_days']) ? (int) $data['stale_days'] : 180,
            isset($data['limit']) ? (int) $data['limit'] : 50,
        ));

        return new JsonResponse(['data' => $view->toArray()], 200);
    }
}
