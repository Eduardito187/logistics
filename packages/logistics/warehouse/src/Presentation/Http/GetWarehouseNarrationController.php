<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\GetWarehouseNarration\GetWarehouseNarration;
use Logistics\Warehouse\Application\Query\GetWarehouseNarration\WarehouseNarrationView;

/**
 * GET /app/warehouse/ai/narration — RECORRIDO GUIADO narrado de un nodo (AI-004, "explicá este almacén"):
 * paradas ordenadas con cámara (`location_ids` para el `flyTo`) y texto TEMPLADO (clave de plantilla +
 * params con números reales). Determinista, por regla. NO trae prosa: el cliente resuelve las plantillas
 * (es.json) y arma el texto; así el texto visible sigue la i18n de la plataforma.
 *
 * Parámetros:
 *  - `node_id` (obligatorio): el nodo. Alcance por nodo W-058.
 */
final class GetWarehouseNarrationController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        /** @var WarehouseNarrationView $view */
        $view = $this->queryBus->ask(new GetWarehouseNarration($data['node_id']));

        return new JsonResponse(['data' => $view->toArray()], 200);
    }
}
