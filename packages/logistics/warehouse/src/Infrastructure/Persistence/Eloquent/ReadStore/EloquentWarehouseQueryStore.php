<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\RotationClassifier;
use Logistics\Warehouse\Domain\Service\StockAgingCalculator;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Throwable;

/**
 * Lado de LECTURA del WMS. Consulta en SQL apoyada en los índices de las tablas (sin cargar agregados en
 * memoria), para escalar a millones de filas. Devuelve primitivos; los ReadModels los envuelven.
 */
final class EloquentWarehouseQueryStore implements WarehouseQueryStore
{
    /** Tope de SKUs distintos que se detallan por bin en el gemelo 3D (el resto no se dibuja como caja). */
    private const CONTENTS_CAP = 6;

    /** Ventana (días) para medir la velocidad de salida que define la clase de rotación A/B/C. */
    private const ROTATION_WINDOW_DAYS = 30;

    public function locationsByNode(
        string $nodeId,
        ?bool $activeOnly = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        $query = DB::table('warehouse_locations')->where('node_id', $nodeId);
        if ($activeOnly === true) {
            $query->where('active', true);
        }

        // UUID v7 = orden temporal de alta; paginado por limit/offset.
        $rows = $query->orderBy('code')->limit(max(1, $limit))->offset(max(0, $offset))->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'node_id' => (string) $row->node_id,
                'code' => (string) $row->code,
                'zone' => (string) $row->zone,
                'aisle' => $row->aisle !== null ? (string) $row->aisle : null,
                'rack' => $row->rack !== null ? (string) $row->rack : null,
                'bin' => $row->bin !== null ? (string) $row->bin : null,
                'active' => (bool) $row->active,
            ];
        }

        return $result;
    }

    public function locationsForSku(
        string $sku,
        ?string $nodeId = null,
        bool $withStockOnly = true,
        int $limit = 100,
        int $offset = 0,
    ): array {
        $query = DB::table('warehouse_location_inventory AS inv')
            ->join('warehouse_locations AS loc', 'loc.id', '=', 'inv.location_id')
            ->where('inv.sku', trim($sku));

        if ($nodeId !== null) {
            $query->where('inv.node_id', $nodeId);
        }
        if ($withStockOnly) {
            $query->where('inv.quantity', '>', 0);
        }

        $rows = $query
            ->orderByDesc('inv.quantity')
            ->orderBy('loc.code')
            ->limit(max(1, $limit))
            ->offset(max(0, $offset))
            ->get([
                'inv.location_id',
                'inv.node_id',
                'loc.code',
                'inv.sku',
                'inv.quantity',
                // Ruta física y coordenadas del bin (OLA VI, F11.1/F11.2): "dónde está" + mini-mapa.
                'loc.zone',
                'loc.aisle',
                'loc.rack',
                'loc.bin',
                'loc.pos_x',
                'loc.pos_y',
                'loc.pos_z',
                'loc.dim_w',
                'loc.dim_d',
                'loc.dim_h',
            ]);

        $result = [];
        foreach ($rows as $row) {
            $zone = (string) $row->zone;
            $aisle = $row->aisle !== null ? (string) $row->aisle : null;
            $rack = $row->rack !== null ? (string) $row->rack : null;
            $bin = $row->bin !== null ? (string) $row->bin : null;

            $result[] = [
                'location_id' => (string) $row->location_id,
                'node_id' => (string) $row->node_id,
                'code' => (string) $row->code,
                'sku' => (string) $row->sku,
                'quantity' => (int) $row->quantity,
                'zone' => $zone,
                'aisle' => $aisle,
                'rack' => $rack,
                'bin' => $bin,
                // Etiqueta legible idéntica a LocationPath.label() ("A · 01 · 03 · B").
                'path_label' => LocationPath::of($zone, $aisle, $rack, $bin)->label(),
                'pos_x' => $row->pos_x !== null ? (float) $row->pos_x : null,
                'pos_y' => $row->pos_y !== null ? (float) $row->pos_y : null,
                'pos_z' => $row->pos_z !== null ? (float) $row->pos_z : null,
                'dim_w' => $row->dim_w !== null ? (float) $row->dim_w : null,
                'dim_d' => $row->dim_d !== null ? (float) $row->dim_d : null,
                'dim_h' => $row->dim_h !== null ? (float) $row->dim_h : null,
            ];
        }

        return $result;
    }

    public function warehouseLayout(string $nodeId): array
    {
        // Envolvente del nodo (una fila o ninguna).
        $layoutRow = DB::table('warehouse_node_layouts')->where('node_id', $nodeId)->first();
        $layout = $layoutRow === null ? null : [
            'node_id' => (string) $layoutRow->node_id,
            'width' => (float) $layoutRow->width,
            'depth' => (float) $layoutRow->depth,
            'height' => (float) $layoutRow->height,
            'exit_x' => $layoutRow->exit_x !== null ? (float) $layoutRow->exit_x : null,
            'exit_y' => $layoutRow->exit_y !== null ? (float) $layoutRow->exit_y : null,
        ];

        // Todos los bins del nodo con su ocupación agregada desde el inventario por ubicación. La ocupación
        // se agrega en una subconsulta (expresiones fijas, sin valores de usuario) y se une por left join
        // para incluir bins vacíos.
        $occupancy = DB::table('warehouse_location_inventory')
            ->select('location_id')
            ->selectRaw('SUM(quantity) AS occupied_qty')
            ->selectRaw('COUNT(DISTINCT sku) AS distinct_skus')
            ->where('node_id', $nodeId)
            ->groupBy('location_id');

        $rows = DB::table('warehouse_locations AS loc')
            ->leftJoinSub($occupancy, 'occ', 'occ.location_id', '=', 'loc.id')
            ->where('loc.node_id', $nodeId)
            ->orderBy('loc.code')
            ->get([
                'loc.id',
                'loc.code',
                'loc.zone',
                'loc.aisle',
                'loc.rack',
                'loc.bin',
                'loc.kind',
                'loc.pos_x',
                'loc.pos_y',
                'loc.pos_z',
                'loc.dim_w',
                'loc.dim_d',
                'loc.dim_h',
                'loc.max_weight_kg',
                'loc.max_volume_m3',
                'occ.occupied_qty',
                'occ.distinct_skus',
            ]);

        // Contenido legible de cada bin (SKUs + dimensiones del catálogo) en UNA sola lectura por todo el
        // nodo; se adjunta solo a los bins COLOCADOS (los que el visor dibuja en 3D).
        $contentsByLocation = $this->contentsByLocation($nodeId);

        // Heatmaps del gemelo (frente A2): clase de rotación por velocidad de salida y antigüedad del stock,
        // ambas derivadas del ledger `warehouse_stock_movements` en UNA lectura por todo el nodo (sin N+1).
        $rotationByLocation = $this->rotationClassByLocation($nodeId);
        $oldestStockByLocation = $this->oldestStockAtByLocation($nodeId);

        $bins = [];
        foreach ($rows as $row) {
            $zone = (string) $row->zone;
            $aisle = $row->aisle !== null ? (string) $row->aisle : null;
            $rack = $row->rack !== null ? (string) $row->rack : null;
            $bin = $row->bin !== null ? (string) $row->bin : null;
            $isPlaced = $row->pos_x !== null && $row->pos_y !== null && $row->pos_z !== null;

            $bins[] = [
                'location_id' => (string) $row->id,
                'code' => (string) $row->code,
                'path_label' => LocationPath::of($zone, $aisle, $rack, $bin)->label(),
                'zone' => $zone,
                'aisle' => $aisle,
                'rack' => $rack,
                'bin' => $bin,
                // Tipo físico (estantería/estante/armario); tolerante a nulos de filas viejas (→ 'rack').
                'kind' => $row->kind !== null ? (string) $row->kind : 'rack',
                'pos_x' => $row->pos_x !== null ? (float) $row->pos_x : null,
                'pos_y' => $row->pos_y !== null ? (float) $row->pos_y : null,
                'pos_z' => $row->pos_z !== null ? (float) $row->pos_z : null,
                'dim_w' => $row->dim_w !== null ? (float) $row->dim_w : null,
                'dim_d' => $row->dim_d !== null ? (float) $row->dim_d : null,
                'dim_h' => $row->dim_h !== null ? (float) $row->dim_h : null,
                'max_weight_kg' => $row->max_weight_kg !== null ? (float) $row->max_weight_kg : null,
                'max_volume_m3' => $row->max_volume_m3 !== null ? (float) $row->max_volume_m3 : null,
                'occupied_qty' => (int) ($row->occupied_qty ?? 0),
                'distinct_skus' => (int) ($row->distinct_skus ?? 0),
                // El volumen usado real (dims de producto × cantidad) no se conoce en el WMS: lo refina el
                // visor/slotting con el catálogo. Aquí queda null para no inventar un dato que no tenemos.
                'used_volume_m3' => null,
                // Heatmaps: clase de rotación (null si el bin no tuvo salidas en la ventana) y fecha de la
                // entrada más antigua con stock vigente (null si el bin no tiene stock).
                'rotation_class' => $rotationByLocation[(string) $row->id] ?? null,
                'oldest_stock_at' => $oldestStockByLocation[(string) $row->id] ?? null,
                // Contenido para dibujar las cajas reales dentro del bin (solo si está colocado).
                'contents' => $isPlaced ? ($contentsByLocation[(string) $row->id] ?? []) : [],
            ];
        }

        return ['layout' => $layout, 'bins' => $bins];
    }

    public function warehouseLayoutAt(string $nodeId, string $at): array
    {
        // Envolvente del nodo (vigente: la geometría no está versionada).
        $layoutRow = DB::table('warehouse_node_layouts')->where('node_id', $nodeId)->first();
        $layout = $layoutRow === null ? null : [
            'node_id' => (string) $layoutRow->node_id,
            'width' => (float) $layoutRow->width,
            'depth' => (float) $layoutRow->depth,
            'height' => (float) $layoutRow->height,
            'exit_x' => $layoutRow->exit_x !== null ? (float) $layoutRow->exit_x : null,
            'exit_y' => $layoutRow->exit_y !== null ? (float) $layoutRow->exit_y : null,
        ];

        // Ocupación RECONSTRUIDA a `$at` desde el ledger: saldo por ubicación y SKUs con saldo > 0.
        $occupancyByLocation = $this->occupancyAt($nodeId, $at);
        $distinctSkusByLocation = $this->distinctSkusAt($nodeId, $at);

        // Geometría vigente de cada bin del nodo (sin join de ocupación: la ocupación viene reconstruida).
        $rows = DB::table('warehouse_locations AS loc')
            ->where('loc.node_id', $nodeId)
            ->orderBy('loc.code')
            ->get([
                'loc.id',
                'loc.code',
                'loc.zone',
                'loc.aisle',
                'loc.rack',
                'loc.bin',
                'loc.kind',
                'loc.pos_x',
                'loc.pos_y',
                'loc.pos_z',
                'loc.dim_w',
                'loc.dim_d',
                'loc.dim_h',
                'loc.max_weight_kg',
                'loc.max_volume_m3',
            ]);

        $bins = [];
        foreach ($rows as $row) {
            $zone = (string) $row->zone;
            $aisle = $row->aisle !== null ? (string) $row->aisle : null;
            $rack = $row->rack !== null ? (string) $row->rack : null;
            $bin = $row->bin !== null ? (string) $row->bin : null;
            $locationId = (string) $row->id;

            $bins[] = [
                'location_id' => $locationId,
                'code' => (string) $row->code,
                'path_label' => LocationPath::of($zone, $aisle, $rack, $bin)->label(),
                'zone' => $zone,
                'aisle' => $aisle,
                'rack' => $rack,
                'bin' => $bin,
                'kind' => $row->kind !== null ? (string) $row->kind : 'rack',
                'pos_x' => $row->pos_x !== null ? (float) $row->pos_x : null,
                'pos_y' => $row->pos_y !== null ? (float) $row->pos_y : null,
                'pos_z' => $row->pos_z !== null ? (float) $row->pos_z : null,
                'dim_w' => $row->dim_w !== null ? (float) $row->dim_w : null,
                'dim_d' => $row->dim_d !== null ? (float) $row->dim_d : null,
                'dim_h' => $row->dim_h !== null ? (float) $row->dim_h : null,
                'max_weight_kg' => $row->max_weight_kg !== null ? (float) $row->max_weight_kg : null,
                'max_volume_m3' => $row->max_volume_m3 !== null ? (float) $row->max_volume_m3 : null,
                // El saldo reconstruido puede ser 0 (bin vacío a esa fecha); nunca negativo.
                'occupied_qty' => max(0, $occupancyByLocation[$locationId] ?? 0),
                'distinct_skus' => $distinctSkusByLocation[$locationId] ?? 0,
                'used_volume_m3' => null,
                // Decisión documentada: en modo histórico NO se reconstruyen rotación ni antigüedad (ambas
                // describen el estado vigente), ni el contenido por SKU con dimensiones del catálogo
                // (requeriría reconstruir el saldo por SKU y cruzar el catálogo: caro y fuera del alcance del
                // time-travel de ocupación). El visor dibuja la caja simple del bin con su ocupación.
                'rotation_class' => null,
                'oldest_stock_at' => null,
                'contents' => [],
            ];
        }

        return ['layout' => $layout, 'bins' => $bins];
    }

    /**
     * Clase de rotación A/B/C por ubicación para el heatmap de rotación: suma las SALIDAS (deltas negativos)
     * de cada ubicación del nodo en la ventana de observación y delega el corte por clases en la política de
     * dominio. Una sola lectura agregada en SQL (sin valores de usuario en la expresión).
     *
     * @return array<string, string>
     */
    private function rotationClassByLocation(string $nodeId): array
    {
        $since = Carbon::now()->subDays(self::ROTATION_WINDOW_DAYS);

        $rows = DB::table('warehouse_stock_movements')
            ->select('location_id')
            ->selectRaw('SUM(-delta) AS out_qty')
            ->where('node_id', $nodeId)
            ->where('delta', '<', 0)
            ->where('occurred_at', '>=', $since)
            ->groupBy('location_id')
            ->get();

        $outByLocation = [];
        foreach ($rows as $row) {
            $outByLocation[(string) $row->location_id] = (int) $row->out_qty;
        }

        return RotationClassifier::classify($outByLocation);
    }

    /**
     * Fecha ISO8601 de la entrada más antigua con stock vigente por ubicación, para el heatmap de antigüedad.
     * Lee TODOS los movimientos del nodo en una consulta (ordenados por ubicación y fecha ascendente) y deja
     * la reconstrucción FIFO a la política de dominio.
     *
     * @return array<string, ?string>
     */
    private function oldestStockAtByLocation(string $nodeId): array
    {
        $rows = DB::table('warehouse_stock_movements')
            ->where('node_id', $nodeId)
            ->orderBy('location_id')
            ->orderBy('occurred_at')
            ->get(['location_id', 'delta', 'occurred_at']);

        /** @var array<string, list<array{delta: int, occurred_at: string}>> $byLocation */
        $byLocation = [];
        foreach ($rows as $row) {
            $byLocation[(string) $row->location_id][] = [
                'delta' => (int) $row->delta,
                'occurred_at' => $this->toIso8601($row->occurred_at),
            ];
        }

        $result = [];
        foreach ($byLocation as $locationId => $movements) {
            $result[$locationId] = StockAgingCalculator::oldestStockAt($movements);
        }

        return $result;
    }

    /**
     * Saldo por ubicación a una fecha: suma de deltas con `occurred_at` <= `$at`. Agregado fijo en SQL.
     *
     * @return array<string, int>
     */
    private function occupancyAt(string $nodeId, string $at): array
    {
        $rows = DB::table('warehouse_stock_movements')
            ->select('location_id')
            ->selectRaw('SUM(delta) AS saldo')
            ->where('node_id', $nodeId)
            ->where('occurred_at', '<=', $at)
            ->groupBy('location_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->location_id] = (int) $row->saldo;
        }

        return $map;
    }

    /**
     * SKUs distintos con saldo > 0 por ubicación a una fecha (deltas con `occurred_at` <= `$at` agrupados por
     * ubicación y SKU, filtrando saldo positivo). Agregado fijo en SQL.
     *
     * @return array<string, int>
     */
    private function distinctSkusAt(string $nodeId, string $at): array
    {
        $rows = DB::table('warehouse_stock_movements')
            ->select('location_id', 'sku')
            ->where('node_id', $nodeId)
            ->where('occurred_at', '<=', $at)
            ->groupBy('location_id', 'sku')
            ->havingRaw('SUM(delta) > 0')
            ->get(['location_id', 'sku']);

        $map = [];
        foreach ($rows as $row) {
            $locationId = (string) $row->location_id;
            $map[$locationId] = ($map[$locationId] ?? 0) + 1;
        }

        return $map;
    }

    /**
     * Normaliza una marca de tiempo del ledger (timestamptz) a texto ISO8601 para el contrato de la API.
     */
    private function toIso8601(mixed $value): string
    {
        return Carbon::parse((string) $value)->toIso8601String();
    }

    /**
     * Contenido legible de cada bin del nodo para el gemelo 3D: las primeras CONTENTS_CAP SKUs por cantidad
     * de cada ubicación con stock, enriquecidas con su nombre y dimensiones físicas (centímetros) del
     * catálogo. La lectura del catálogo es CROSS-CONTEXT y TOLERANTE, en UNA sola consulta batcheada por todo
     * el nodo (sin N+1); si falla, el nombre cae al SKU y las dimensiones quedan nulas (el visor dibuja la
     * caja simple del bin en ese caso).
     *
     * @return array<string, list<array{sku: string, name: string, qty: int, l_cm: float | null, w_cm: float | null, h_cm: float | null}>>
     */
    private function contentsByLocation(string $nodeId): array
    {
        // Filas de inventario del nodo ordenadas por ubicación y cantidad desc (así el recorte por bin toma
        // primero las SKUs con más unidades, que son las que más "llenan" la caja).
        $invRows = DB::table('warehouse_location_inventory')
            ->where('node_id', $nodeId)
            ->where('quantity', '>', 0)
            ->orderBy('location_id')
            ->orderByDesc('quantity')
            ->get(['location_id', 'sku', 'quantity']);

        /** @var array<string, list<array{sku: string, qty: int}>> $byLocation */
        $byLocation = [];
        /** @var array<string, true> $skuSet */
        $skuSet = [];
        foreach ($invRows as $row) {
            $locationId = (string) $row->location_id;
            if (count($byLocation[$locationId] ?? []) >= self::CONTENTS_CAP) {
                continue;
            }
            $sku = (string) $row->sku;
            $byLocation[$locationId][] = ['sku' => $sku, 'qty' => (int) $row->quantity];
            $skuSet[$sku] = true;
        }

        if ($byLocation === []) {
            return [];
        }

        $catalog = $this->catalogDimensions(array_keys($skuSet));

        $contents = [];
        foreach ($byLocation as $locationId => $items) {
            $list = [];
            foreach ($items as $item) {
                $spec = $catalog[$item['sku']] ?? null;
                $list[] = [
                    'sku' => $item['sku'],
                    'name' => $spec !== null ? $spec['name'] : $item['sku'],
                    'qty' => $item['qty'],
                    'l_cm' => $spec !== null ? $spec['l_cm'] : null,
                    'w_cm' => $spec !== null ? $spec['w_cm'] : null,
                    'h_cm' => $spec !== null ? $spec['h_cm'] : null,
                ];
            }
            $contents[$locationId] = $list;
        }

        return $contents;
    }

    /**
     * Lectura CROSS-CONTEXT y TOLERANTE del catálogo (commerce/catalog): nombre y dimensiones físicas (cm)
     * por SKU canónico en UNA sola consulta. No importa modelos Eloquent del catálogo ni acopla al package
     * (DB directo, como otras páginas del admin). Mapa vacío si la tabla no existe o la consulta falla.
     *
     * @param  list<string>                                                                                   $skus
     * @return array<string, array{name: string, l_cm: float | null, w_cm: float | null, h_cm: float | null}>
     */
    private function catalogDimensions(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        try {
            $rows = DB::table('commerce_products')
                ->whereIn('canonical_sku', $skus)
                ->get(['canonical_sku', 'name', 'length_cm', 'width_cm', 'height_cm']);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->canonical_sku] = [
                'name' => (string) $row->name,
                'l_cm' => $row->length_cm !== null ? (float) $row->length_cm : null,
                'w_cm' => $row->width_cm !== null ? (float) $row->width_cm : null,
                'h_cm' => $row->height_cm !== null ? (float) $row->height_cm : null,
            ];
        }

        return $map;
    }

    public function inventoryByLocation(string $locationId): array
    {
        $rows = DB::table('warehouse_location_inventory AS inv')
            ->join('warehouse_locations AS loc', 'loc.id', '=', 'inv.location_id')
            ->where('inv.location_id', $locationId)
            ->orderBy('inv.sku')
            ->get(['inv.location_id', 'loc.code', 'inv.sku', 'inv.quantity']);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'location_id' => (string) $row->location_id,
                'code' => (string) $row->code,
                'sku' => (string) $row->sku,
                'quantity' => (int) $row->quantity,
            ];
        }

        return $result;
    }

    public function pickPlanForSku(
        string $sku,
        ?string $nodeId = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        // Disponible = cantidad vigente menos lo reservado por picks en curso. Se calcula en SQL con una
        // expresión fija (sin valores de usuario): recoger primero de donde más hay libre.
        $query = DB::table('warehouse_location_inventory AS inv')
            ->join('warehouse_locations AS loc', 'loc.id', '=', 'inv.location_id')
            ->where('inv.sku', trim($sku))
            ->whereRaw('inv.quantity - inv.reserved > 0');

        if ($nodeId !== null) {
            $query->where('inv.node_id', $nodeId);
        }

        $rows = $query
            ->orderByRaw('inv.quantity - inv.reserved DESC')
            ->orderBy('loc.code')
            ->limit(max(1, $limit))
            ->offset(max(0, $offset))
            ->get([
                'inv.location_id',
                'inv.node_id',
                'loc.code',
                'inv.sku',
                'inv.quantity',
                'inv.reserved',
            ]);

        $result = [];
        foreach ($rows as $row) {
            $quantity = (int) $row->quantity;
            $reserved = (int) $row->reserved;
            $result[] = [
                'location_id' => (string) $row->location_id,
                'node_id' => (string) $row->node_id,
                'code' => (string) $row->code,
                'sku' => (string) $row->sku,
                'quantity' => $quantity,
                'reserved' => $reserved,
                'available' => $quantity - $reserved,
            ];
        }

        return $result;
    }

    public function resolveBarcode(string $barcode): ?string
    {
        $row = DB::table('warehouse_product_barcodes')
            ->where('barcode', $barcode)
            ->first(['sku']);

        return $row !== null ? (string) $row->sku : null;
    }

    public function cycleCounts(
        ?string $nodeId = null,
        ?string $sku = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        $query = DB::table('warehouse_cycle_counts AS cc')
            ->leftJoin('warehouse_locations AS loc', 'loc.id', '=', 'cc.location_id');

        if ($nodeId !== null) {
            $query->where('cc.node_id', $nodeId);
        }
        if ($sku !== null) {
            $query->where('cc.sku', trim($sku));
        }

        $rows = $query
            ->orderByDesc('cc.counted_at')
            ->limit(max(1, $limit))
            ->offset(max(0, $offset))
            ->get([
                'cc.id',
                'cc.node_id',
                'cc.location_id',
                'loc.code',
                'cc.sku',
                'cc.system_quantity',
                'cc.counted_quantity',
                'cc.delta',
                'cc.counted_by',
                'cc.counted_at',
            ]);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'node_id' => (string) $row->node_id,
                'location_id' => (string) $row->location_id,
                'code' => $row->code !== null ? (string) $row->code : null,
                'sku' => (string) $row->sku,
                'system_quantity' => (int) $row->system_quantity,
                'counted_quantity' => (int) $row->counted_quantity,
                'delta' => (int) $row->delta,
                'counted_by' => $row->counted_by !== null ? (string) $row->counted_by : null,
                'counted_at' => (string) $row->counted_at,
            ];
        }

        return $result;
    }

    public function physicalOnHandByNode(string $nodeId, int $limit = 1000): array
    {
        // Suma de cantidad y reservado por SKU para el nodo. Expresiones fijas (sin valores de usuario).
        $rows = DB::table('warehouse_location_inventory')
            ->where('node_id', $nodeId)
            ->selectRaw('sku, SUM(quantity) AS physical_qty, SUM(reserved) AS reserved')
            ->groupBy('sku')
            ->orderBy('sku')
            ->limit(max(1, $limit))
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'sku' => (string) $row->sku,
                'physical_qty' => (int) $row->physical_qty,
                'reserved' => (int) $row->reserved,
            ];
        }

        return $result;
    }
}
