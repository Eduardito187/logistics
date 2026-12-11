<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

use DateTimeImmutable;

/**
 * Arma la {@see WarehouseSceneView} a partir del layout primitivo del nodo (el MISMO que entrega
 * `WarehouseQueryStore::warehouseLayout`, ya cacheado en Valkey, W-068). No consulta la base: transforma. Así
 * la escena reusa la caché de layout y los snapshots (RT-002) sin un segundo camino de lectura.
 *
 * Qué hace con cada bin:
 *  - lo descarta de la escena si no está COLOCADO (sin coordenadas o sin tamaño): no se puede pintar; se cuenta
 *    aparte (`unplaced`) para que el cliente lo sepa;
 *  - calcula la ocupación volumétrica (used/max) cuando hay volúmenes, y los días de antigüedad del stock más
 *    viejo respecto de `$now`;
 *  - resuelve color (bucket + hex) con el modo elegido y asigna el chunk espacial (DX-001);
 *  - reduce la etiqueta a lo justo: código del bin y el producto principal «Nombre (SKU)» si lo hay.
 *
 * PHP puro y sin estado (Octane-safe): recibe el teselador, el colorizador y el `$now` como colaboradores.
 */
final readonly class SceneBuilder
{
    public function __construct(
        private SceneTiler $tiler,
        private SceneColorizer $colorizer,
    ) {}

    /**
     * @param array{layout: ?array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}, bins: list<array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>}>} $data
     * @param array{col: int, row: int}|null                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       $chunkFilter solo los bins de este chunk (DX-001); null = toda la escena
     */
    public function build(string $nodeId, array $data, DateTimeImmutable $now, ?array $chunkFilter = null): WarehouseSceneView
    {
        $layout = $data['layout'];
        $envelope = $layout === null ? null : [
            'width' => $layout['width'],
            'depth' => $layout['depth'],
            'height' => $layout['height'],
            'exit_x' => $layout['exit_x'],
            'exit_y' => $layout['exit_y'],
        ];

        // Primera pasada: separar colocados de no colocados y juntar los puntos de piso para el origen.
        $placedRows = [];
        $unplaced = 0;
        $points = [];
        foreach ($data['bins'] as $row) {
            if (!$this->isPlaced($row)) {
                $unplaced++;

                continue;
            }
            $placedRows[] = $row;
            $points[] = ['x' => (float) $row['pos_x'], 'y' => (float) $row['pos_y']];
        }

        $origin = $this->tiler->origin(
            $layout !== null ? $layout['width'] : null,
            $layout !== null ? $layout['depth'] : null,
            $points,
        );

        // Dimensiones de la grilla: de la envolvente si hay; si no, del bounding box de los puntos.
        [$gridWidth, $gridDepth] = $this->gridExtent($layout, $points, $origin);
        $dims = $this->tiler->dimensions($gridWidth, $gridDepth);

        // Segunda pasada: construir cada bin y acumular el manifiesto de chunks (sobre TODOS los colocados).
        $bins = [];
        /** @var array<string, array{col: int, row: int, count: int}> $chunkCounts */
        $chunkCounts = [];
        foreach ($placedRows as $row) {
            $chunk = $this->tiler->chunkFor((float) $row['pos_x'], (float) $row['pos_y'], $origin['x'], $origin['y']);

            $key = $chunk['col'].':'.$chunk['row'];
            if (!isset($chunkCounts[$key])) {
                $chunkCounts[$key] = ['col' => $chunk['col'], 'row' => $chunk['row'], 'count' => 0];
            }
            $chunkCounts[$key]['count']++;

            if ($chunkFilter !== null && ($chunk['col'] !== $chunkFilter['col'] || $chunk['row'] !== $chunkFilter['row'])) {
                continue;
            }

            $bins[] = $this->binView($row, $chunk, $now);
        }

        return new WarehouseSceneView(
            $nodeId,
            $this->colorizer->mode(),
            $envelope,
            [
                'cell' => $this->tiler->cellSize(),
                'cols' => $dims['cols'],
                'rows' => $dims['rows'],
                'origin_x' => $origin['x'],
                'origin_y' => $origin['y'],
            ],
            $chunkFilter,
            $bins,
            array_values($chunkCounts),
            count($placedRows),
            $unplaced,
        );
    }

    /**
     * @param array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>} $row
     * @param array{col: int, row: int}                                                                                                                                                                                                                                                                                                                                                                                                                                                                             $chunk
     */
    private function binView(array $row, array $chunk, DateTimeImmutable $now): SceneBinView
    {
        $occupancy = $this->occupancy($row['used_volume_m3'], $row['max_volume_m3']);
        $ageDays = $this->ageDays($row['oldest_stock_at'], $now);

        $bucket = $this->colorizer->bucketFor([
            'occupancy' => $occupancy,
            'occupied_qty' => $row['occupied_qty'],
            'rotation_class' => $row['rotation_class'],
            'age_days' => $ageDays,
        ]);

        return new SceneBinView(
            $row['location_id'],
            $row['code'],
            $this->topLabel($row['contents']),
            (float) $row['pos_x'],
            (float) $row['pos_y'],
            (float) $row['pos_z'],
            (float) $row['dim_w'],
            (float) $row['dim_d'],
            (float) $row['dim_h'],
            $this->colorizer->colorFor($bucket),
            $bucket,
            $occupancy,
            $chunk['col'],
            $chunk['row'],
        );
    }

    /**
     * @param array{pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float} $row
     */
    private function isPlaced(array $row): bool
    {
        return $row['pos_x'] !== null && $row['pos_y'] !== null && $row['pos_z'] !== null
            && $row['dim_w'] !== null && $row['dim_d'] !== null && $row['dim_h'] !== null;
    }

    private function occupancy(?float $used, ?float $max): ?float
    {
        if ($used === null || $max === null || $max <= 0.0) {
            return null;
        }

        return round(max(0.0, min(1.0, $used / $max)), 4);
    }

    private function ageDays(?string $oldestStockAt, DateTimeImmutable $now): ?int
    {
        if ($oldestStockAt === null || trim($oldestStockAt) === '') {
            return null;
        }

        try {
            $oldest = new DateTimeImmutable($oldestStockAt);
        } catch (\Exception) {
            return null;
        }

        $days = (int) floor(($now->getTimestamp() - $oldest->getTimestamp()) / 86400);

        return max(0, $days);
    }

    /**
     * Etiqueta del producto principal del bin «Nombre (SKU)» (el primero que lista el store, el de mayor
     * cantidad), o null si el bin no tiene contenido conocido. Nunca "bulto" (regla de etiquetado).
     *
     * @param list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}> $contents
     */
    private function topLabel(array $contents): ?string
    {
        if ($contents === []) {
            return null;
        }

        $first = $contents[0];
        $name = trim($first['name']);
        $sku = trim($first['sku']);

        if ($name === '') {
            return $sku === '' ? null : $sku;
        }

        return $sku === '' ? $name : $name.' ('.$sku.')';
    }

    /**
     * Ancho/profundidad a cubrir por la grilla: de la envolvente si existe; si no, del bounding box de los
     * puntos relativo al origen (al menos la celda, para no degenerar).
     *
     * @param  array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null $layout
     * @param  list<array{x: float, y: float}>                                                                        $points
     * @param  array{x: float, y: float}                                                                              $origin
     * @return array{0: float, 1: float}
     */
    private function gridExtent(?array $layout, array $points, array $origin): array
    {
        if ($layout !== null) {
            return [$layout['width'], $layout['depth']];
        }

        if ($points === []) {
            return [$this->tiler->cellSize(), $this->tiler->cellSize()];
        }

        $maxX = $origin['x'];
        $maxY = $origin['y'];
        foreach ($points as $point) {
            $maxX = max($maxX, $point['x']);
            $maxY = max($maxY, $point['y']);
        }

        return [max($this->tiler->cellSize(), $maxX - $origin['x']), max($this->tiler->cellSize(), $maxY - $origin['y'])];
    }
}
