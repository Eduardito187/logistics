<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

/**
 * Escena del gemelo 3D de un nodo, lista para pintar (RT-002): la envolvente, el manifiesto de teselado
 * (DX-001) y los bins ya coloreados y reducidos. Dos representaciones de salida:
 *
 *  - `toArray()` (rich): un objeto por bin, legible y estable como contrato.
 *  - `toPacked()` (columnar): arreglos paralelos pensados para cargarse en typed arrays del cliente
 *    (`Float32Array` de posiciones/tamaños) y comprimir mejor (DX-003b) — menos repetición de claves.
 *
 * `bins` ya viene filtrada al chunk pedido (si lo hubo); `chunks` es el manifiesto COMPLETO (todos los chunks
 * no vacíos con su conteo) para que un cliente con streaming sepa qué regiones pedir. Primitivo puro.
 */
final readonly class WarehouseSceneView
{
    /**
     * @param array{width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null $envelope
     * @param array{cell: float, cols: int, rows: int, origin_x: float, origin_y: float}            $tiling
     * @param array{col: int, row: int}|null                                                        $chunk
     * @param list<SceneBinView>                                                                     $bins
     * @param list<array{col: int, row: int, count: int}>                                            $chunks
     */
    public function __construct(
        public string $nodeId,
        public string $colorMode,
        public ?array $envelope,
        public array $tiling,
        public ?array $chunk,
        public array $bins,
        public array $chunks,
        public int $placed,
        public int $unplaced,
    ) {}

    /**
     * Forma rica (un objeto por bin). `unit` fija la unidad (metros) para que el cliente no asuma.
     *
     * @return array{node_id: string, color_mode: string, unit: string, format: string, envelope: array{width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null, tiling: array{cell: float, cols: int, rows: int, origin_x: float, origin_y: float}, chunk: array{col: int, row: int}|null, chunks: list<array{col: int, row: int, count: int}>, placed: int, unplaced: int, total: int, count: int, bins: list<array{i: string, lbl: string, top: ?string, x: float, y: float, z: float, w: float, d: float, h: float, c: string, b: int, o: ?float, cx: int, cy: int}>}
     */
    public function toArray(): array
    {
        $payload = $this->meta('rich');
        $payload['bins'] = array_map(static fn (SceneBinView $bin): array => $bin->toArray(), $this->bins);

        return $payload;
    }

    /**
     * Forma columnar (typed-array friendly). `pos`/`dim` son triples planos [x,y,z,...]/[w,d,h,...]; el
     * resto, arreglos paralelos por índice de bin.
     *
     * @return array{node_id: string, color_mode: string, unit: string, format: string, envelope: array{width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null, tiling: array{cell: float, cols: int, rows: int, origin_x: float, origin_y: float}, chunk: array{col: int, row: int}|null, chunks: list<array{col: int, row: int, count: int}>, placed: int, unplaced: int, total: int, count: int, ids: list<string>, labels: list<string>, pos: list<float>, dim: list<float>, colors: list<string>, buckets: list<int>, occ: list<?float>, chunk_xy: list<int>}
     */
    public function toPacked(): array
    {
        $ids = [];
        $labels = [];
        $pos = [];
        $dim = [];
        $colors = [];
        $buckets = [];
        $occ = [];
        $chunkXy = [];

        foreach ($this->bins as $bin) {
            $ids[] = $bin->id;
            $labels[] = $bin->label;
            $pos[] = $bin->x;
            $pos[] = $bin->y;
            $pos[] = $bin->z;
            $dim[] = $bin->w;
            $dim[] = $bin->d;
            $dim[] = $bin->h;
            $colors[] = $bin->color;
            $buckets[] = $bin->bucket;
            $occ[] = $bin->occupancy;
            $chunkXy[] = $bin->chunkCol;
            $chunkXy[] = $bin->chunkRow;
        }

        $payload = $this->meta('packed');
        $payload['ids'] = $ids;
        $payload['labels'] = $labels;
        $payload['pos'] = $pos;
        $payload['dim'] = $dim;
        $payload['colors'] = $colors;
        $payload['buckets'] = $buckets;
        $payload['occ'] = $occ;
        $payload['chunk_xy'] = $chunkXy;

        return $payload;
    }

    /**
     * Cabecera común a ambas formas.
     *
     * @return array{node_id: string, color_mode: string, unit: string, format: string, envelope: array{width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null, tiling: array{cell: float, cols: int, rows: int, origin_x: float, origin_y: float}, chunk: array{col: int, row: int}|null, chunks: list<array{col: int, row: int, count: int}>, placed: int, unplaced: int, total: int, count: int}
     */
    private function meta(string $format): array
    {
        return [
            'node_id' => $this->nodeId,
            'color_mode' => $this->colorMode,
            'unit' => 'm',
            'format' => $format,
            'envelope' => $this->envelope,
            'tiling' => $this->tiling,
            'chunk' => $this->chunk,
            'chunks' => $this->chunks,
            'placed' => $this->placed,
            'unplaced' => $this->unplaced,
            'total' => $this->placed + $this->unplaced,
            'count' => count($this->bins),
        ];
    }
}
