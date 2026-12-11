<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

/**
 * Export glTF 2.0 del estado actual del gemelo (DX-002): un documento glTF (JSON) autocontenido —la geometría
 * va embebida como buffer base64 en un data URI— para compartir, abrir offline o llevar a VR, sin servidor.
 *
 * Cómo se arma, cuidando el tamaño (DX-003b):
 *  - UNA sola geometría: un cubo unitario (0..1) compartido por todos los bins; cada bin es un `node` con
 *    `translation` (su esquina) y `scale` (su tamaño). No se duplica geometría por bin.
 *  - UN material por BUCKET de color (no uno por bin): como el colorizador discretiza el color, los materiales
 *    son pocos; cada bin apunta al mesh del material de su bucket.
 *
 * Ejes: el almacén es Z-arriba (x, y en el piso, z la altura); glTF es Y-arriba. Se mapea
 * (x, y, z) → (x, z, y). La unidad es el METRO (la del almacén; ojo con el gotcha cm↔m del catálogo).
 *
 * PHP puro y sin estado (Octane-safe): recibe la escena ya construida ({@see WarehouseSceneView}) y la
 * serializa; no consulta nada.
 */
final readonly class SceneGltfBuilder
{
    /** Tope de nodos (bins) en el export para acotar el payload; el resto se omite y se marca truncado. */
    public const int MAX_NODES = 20000;

    /** Vértices del cubo unitario (0..1), 8 × (x,y,z). */
    private const array CUBE_VERTICES = [
        0, 0, 0, 1, 0, 0, 1, 1, 0, 0, 1, 0,
        0, 0, 1, 1, 0, 1, 1, 1, 1, 0, 1, 1,
    ];

    /** Índices de las 12 caras triangulares del cubo. */
    private const array CUBE_INDICES = [
        0, 2, 1, 0, 3, 2, // fondo
        4, 5, 6, 4, 6, 7, // frente
        0, 1, 5, 0, 5, 4, // inferior
        3, 7, 6, 3, 6, 2, // superior
        0, 4, 7, 0, 7, 3, // izquierda
        1, 2, 6, 1, 6, 5, // derecha
    ];

    /**
     * Documento glTF del estado actual de la escena. `truncated` queda en los stats (ver {@see stats}).
     *
     * @return array<string, mixed>
     */
    public function build(WarehouseSceneView $scene): array
    {
        $bins = array_slice($scene->bins, 0, self::MAX_NODES);

        // Materiales por bucket presente (color estable por bucket). bucket → índice de material/mesh.
        $materials = [];
        $materialIndexByBucket = [];
        foreach ($bins as $bin) {
            if (!array_key_exists($bin->bucket, $materialIndexByBucket)) {
                $materialIndexByBucket[$bin->bucket] = count($materials);
                $materials[] = $this->material($bin->color);
            }
        }
        if ($materials === []) {
            // Escena vacía: un material neutro para que el mesh base siga siendo válido.
            $materials[] = $this->material('#9ca3af');
        }

        // Un mesh (cubo) por material; todos comparten los mismos accessors de geometría.
        $meshes = [];
        foreach ($materials as $index => $_material) {
            $meshes[] = [
                'name' => 'bin-material-'.$index,
                'primitives' => [[
                    'attributes' => ['POSITION' => 0],
                    'indices' => 1,
                    'material' => $index,
                ]],
            ];
        }

        $nodes = [];
        $childIndexes = [];
        foreach ($bins as $bin) {
            $childIndexes[] = count($nodes);
            $nodes[] = [
                'name' => $bin->id,
                'mesh' => $materialIndexByBucket[$bin->bucket] ?? 0,
                // (x, y, z) del almacén → (x, z, y) de glTF (Y-arriba).
                'translation' => [$bin->x, $bin->z, $bin->y],
                'scale' => [$bin->w, $bin->h, $bin->d],
            ];
        }

        // Nodo raíz que agrupa todos los bins (escena con un solo root).
        $rootIndex = count($nodes);
        $nodes[] = ['name' => 'warehouse-'.$scene->nodeId, 'children' => $childIndexes];

        [$buffer, $byteLength, $indicesLength] = $this->geometryBuffer();

        return [
            'asset' => ['version' => '2.0', 'generator' => 'dismac-logistics-warehouse-scene'],
            'scene' => 0,
            'scenes' => [['nodes' => [$rootIndex]]],
            'nodes' => $nodes,
            'meshes' => $meshes,
            'materials' => $materials,
            'accessors' => [
                // 0: POSITION (float vec3, 8 vértices).
                [
                    'bufferView' => 1,
                    'componentType' => 5126, // FLOAT
                    'count' => 8,
                    'type' => 'VEC3',
                    'min' => [0, 0, 0],
                    'max' => [1, 1, 1],
                ],
                // 1: índices (ushort scalar).
                [
                    'bufferView' => 0,
                    'componentType' => 5123, // UNSIGNED_SHORT
                    'count' => count(self::CUBE_INDICES),
                    'type' => 'SCALAR',
                ],
            ],
            'bufferViews' => [
                // 0: índices al inicio del buffer.
                ['buffer' => 0, 'byteOffset' => 0, 'byteLength' => $indicesLength, 'target' => 34963],
                // 1: posiciones tras los índices.
                ['buffer' => 0, 'byteOffset' => $indicesLength, 'byteLength' => $byteLength - $indicesLength, 'target' => 34962],
            ],
            'buffers' => [[
                'byteLength' => $byteLength,
                'uri' => 'data:application/octet-stream;base64,'.$buffer,
            ]],
        ];
    }

    /**
     * Stats del export para el reporte/cabeceras (no van dentro del glTF): cuántos bins se incluyeron y si se
     * truncó por el tope.
     *
     * @return array{nodes: int, materials: int, truncated: bool}
     */
    public function stats(WarehouseSceneView $scene): array
    {
        $included = min(count($scene->bins), self::MAX_NODES);

        $buckets = [];
        foreach (array_slice($scene->bins, 0, self::MAX_NODES) as $bin) {
            $buckets[$bin->bucket] = true;
        }

        return [
            'nodes' => $included,
            'materials' => max(1, count($buckets)),
            'truncated' => count($scene->bins) > self::MAX_NODES,
        ];
    }

    /**
     * Material PBR opaco con el color base del bucket.
     *
     * @return array{name: string, pbrMetallicRoughness: array{baseColorFactor: array{0: float, 1: float, 2: float, 3: float}, metallicFactor: float, roughnessFactor: float}}
     */
    private function material(string $hex): array
    {
        [$r, $g, $b] = $this->rgb($hex);

        return [
            'name' => $hex,
            'pbrMetallicRoughness' => [
                'baseColorFactor' => [$r, $g, $b, 1.0],
                'metallicFactor' => 0.0,
                'roughnessFactor' => 1.0,
            ],
        ];
    }

    /**
     * Convierte `#rrggbb` a tres floats 0..1; gris medio si el hex no es válido.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    private function rgb(string $hex): array
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) !== 6 || !ctype_xdigit($clean)) {
            return [0.6, 0.6, 0.6];
        }

        return [
            round(hexdec(substr($clean, 0, 2)) / 255, 4),
            round(hexdec(substr($clean, 2, 2)) / 255, 4),
            round(hexdec(substr($clean, 4, 2)) / 255, 4),
        ];
    }

    /**
     * Buffer binario (base64) con los índices (ushort) seguidos de las posiciones (float32); el corte entre
     * ambos queda alineado a 4 bytes. Devuelve [base64, byteLength total, byteLength de los índices].
     *
     * @return array{0: string, 1: int, 2: int}
     */
    private function geometryBuffer(): array
    {
        $indices = pack('v*', ...self::CUBE_INDICES);
        // Relleno a múltiplo de 4 bytes para que el accessor de floats que sigue quede alineado.
        $indices .= str_repeat("\0", (4 - (strlen($indices) % 4)) % 4);

        $positions = pack('g*', ...array_map(static fn (int $v): float => (float) $v, self::CUBE_VERTICES));

        $binary = $indices.$positions;

        return [base64_encode($binary), strlen($binary), strlen($indices)];
    }
}
