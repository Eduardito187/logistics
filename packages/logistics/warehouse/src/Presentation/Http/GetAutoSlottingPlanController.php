<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\AutoSlottingPlanView;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\GetAutoSlottingPlan;

/**
 * GET /app/warehouse/ai/slotting — plan de AUTO-SLOTTING de un nodo (AI-001): sugerencias deterministas
 * "antes/después" para adelantar la mercadería de alta rotación hacia el frente de picking/muelle. Regla
 * sobre el layout cacheado (sin ML). Para que el gemelo 3D pinte origen/destino y las liste.
 *
 * Parámetros:
 *  - `node_id` (obligatorio): el nodo (el layout es pesado; uno por llamada). Alcance por nodo W-058.
 *  - `limit`   : tope de sugerencias de mayor ganancia (1..100; por defecto 10). El handler lo acota.
 */
final class GetAutoSlottingPlanController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string, limit?: int|null} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        /** @var AutoSlottingPlanView $view */
        $view = $this->queryBus->ask(new GetAutoSlottingPlan(
            $data['node_id'],
            isset($data['limit']) ? (int) $data['limit'] : 10,
        ));

        return new JsonResponse(['data' => $view->toArray()], 200);
    }
}
