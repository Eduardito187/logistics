<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\SimulateAisleCongestion\AisleCongestionView;
use Logistics\Warehouse\Application\Query\SimulateAisleCongestion\SimulateAisleCongestion;

/**
 * GET /app/warehouse/ai/congestion — SIMULACIÓN de congestión de pasillos y muelle de un nodo (AI-003):
 * ESTIMACIÓN determinista por regla (NO un pronóstico; la respuesta la marca con `estimate: true`), para
 * colorear pasillos en el gemelo/mapa.
 *
 * Parámetros:
 *  - `node_id`    (obligatorio): el nodo. Alcance por nodo W-058.
 *  - `dock_doors` : puertas de muelle para el cuello de botella (1..50; por defecto 2).
 *  - `limit`      : tope de filas (por defecto 50).
 *
 * El perfil de demanda por ventana horaria usa el DEFAULT del simulador: un perfil a medida por query GET es
 * incómodo (lista de objetos); se expondrá por POST si el cliente lo necesita.
 */
final class SimulateAisleCongestionController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string, dock_doors?: int|null, limit?: int|null} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
            'dock_doors' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        /** @var AisleCongestionView $view */
        $view = $this->queryBus->ask(new SimulateAisleCongestion(
            $data['node_id'],
            [],
            isset($data['dock_doors']) ? (int) $data['dock_doors'] : 2,
            isset($data['limit']) ? (int) $data['limit'] : 50,
        ));

        return new JsonResponse(['data' => $view->toArray()], 200);
    }
}
