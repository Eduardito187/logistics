<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf\GetWarehouseSceneGltf;
use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;
use Logistics\Warehouse\Application\Query\Scene\SceneTiler;
use Logistics\Warehouse\Application\Query\Scene\WarehouseSceneGltfView;

/**
 * GET /app/warehouse/scene.gltf — export glTF 2.0 del estado actual del gemelo de UN nodo (DX-002). Devuelve
 * el documento glTF (JSON) autocontenido, descargable; los stats del export viajan en cabeceras `X-Scene-*`
 * para no contaminar el glTF.
 *
 * Parámetros: `node_id` (obligatorio, alcance W-058), `mode` (color, por defecto occupancy) y `cell` (solo
 * afecta al color por ocupación/rotación, no al export en sí). Sin teselar: el export es del nodo completo.
 */
final class ExportWarehouseSceneGltfController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{node_id: string, mode?: string|null, cell?: numeric-string|null} $data */
        $data = $request->validate([
            'node_id' => ['required', 'uuid'],
            'mode' => ['sometimes', 'nullable', 'string'],
            'cell' => ['sometimes', 'nullable', 'numeric', 'min:1', 'max:1000'],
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

        /** @var WarehouseSceneGltfView $view */
        $view = $this->queryBus->ask(new GetWarehouseSceneGltf($data['node_id'], $mode, $cell));

        return new JsonResponse($view->gltf, 200, [
            'Content-Type' => 'model/gltf+json',
            'Content-Disposition' => 'attachment; filename="warehouse-'.$data['node_id'].'.gltf"',
            'X-Scene-Nodes' => (string) $view->stats['nodes'],
            'X-Scene-Materials' => (string) $view->stats['materials'],
            'X-Scene-Truncated' => $view->stats['truncated'] ? '1' : '0',
        ]);
    }
}
