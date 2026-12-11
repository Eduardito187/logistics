<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\GetWarehouseScene\GetWarehouseScene;
use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;
use Logistics\Warehouse\Application\Query\Scene\SceneTiler;
use Logistics\Warehouse\Application\Query\Scene\WarehouseSceneView;

/**
 * GET /app/warehouse/scene — ESCENA del gemelo 3D de UN nodo (RT-002): lo mínimo para pintarlo (posición,
 * tamaño y color por bin), teselado por regiones (DX-001) y reusando el layout cacheado (W-068).
 *
 * Parámetros:
 *  - `node_id`  (obligatorio): el nodo; el layout es pesado, así que se acota a uno por llamada. Alcance W-058.
 *  - `mode`     : modo de color (occupancy | rotation | aging); por defecto occupancy.
 *  - `cell`     : lado de la celda del teselado en metros; por defecto el de config.
 *  - `chunk_col`+`chunk_row`: si vienen AMBOS, devuelve SOLO ese chunk (streaming); si no, toda la escena.
 *  - `format`   : `rich` (un objeto por bin, por defecto) o `packed` (columnar, typed-array friendly, DX-003b).
 */
final class GetWarehouseSceneController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string, mode?: string|null, cell?: numeric-string|null, chunk_col?: int|null, chunk_row?: int|null, format?: string|null} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
            'mode' => ['sometimes', 'nullable', 'string'],
            'cell' => ['sometimes', 'nullable', 'numeric', 'min:1', 'max:1000'],
            'chunk_col' => ['sometimes', 'nullable', 'integer'],
            'chunk_row' => ['sometimes', 'nullable', 'integer'],
            'format' => ['sometimes', 'nullable', 'in:rich,packed'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        $mode = isset($data['mode']) && SceneColorizer::isMode((string) $data['mode'])
            ? (string) $data['mode']
            : SceneColorizer::MODE_OCCUPANCY;

        $cell = isset($data['cell']) && is_numeric($data['cell'])
            ? (float) $data['cell']
            : (float) config('logistics-warehouse.scene.tile_size_m', SceneTiler::DEFAULT_CELL_SIZE_M);

        // El chunk requiere columna Y fila: con solo una, se ignora y se devuelve la escena completa.
        $chunkCol = isset($data['chunk_col']) && isset($data['chunk_row']) ? (int) $data['chunk_col'] : null;
        $chunkRow = isset($data['chunk_col']) && isset($data['chunk_row']) ? (int) $data['chunk_row'] : null;

        /** @var WarehouseSceneView $view */
        $view = $this->queryBus->ask(new GetWarehouseScene($data['node_id'], $mode, $cell, $chunkCol, $chunkRow));

        $payload = (($data['format'] ?? 'rich') === 'packed') ? $view->toPacked() : $view->toArray();

        return new JsonResponse(['data' => $payload], 200);
    }
}
