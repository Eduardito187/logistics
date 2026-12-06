<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore;

use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;

/**
 * Lado de LECTURA del WMS. Consulta en SQL apoyada en los índices de las tablas (sin cargar agregados en
 * memoria), para escalar a millones de filas. Devuelve primitivos; los ReadModels los envuelven.
 */
final class EloquentWarehouseQueryStore implements WarehouseQueryStore
{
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

        $bins = [];
        foreach ($rows as $row) {
            $zone = (string) $row->zone;
            $aisle = $row->aisle !== null ? (string) $row->aisle : null;
            $rack = $row->rack !== null ? (string) $row->rack : null;
            $bin = $row->bin !== null ? (string) $row->bin : null;

            $bins[] = [
                'location_id' => (string) $row->id,
                'code' => (string) $row->code,
                'path_label' => LocationPath::of($zone, $aisle, $rack, $bin)->label(),
                'zone' => $zone,
                'aisle' => $aisle,
                'rack' => $rack,
                'bin' => $bin,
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
            ];
        }

        return ['layout' => $layout, 'bins' => $bins];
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
