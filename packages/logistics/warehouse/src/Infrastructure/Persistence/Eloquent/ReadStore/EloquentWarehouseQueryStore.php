<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore;

use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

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
            ]);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'location_id' => (string) $row->location_id,
                'node_id' => (string) $row->node_id,
                'code' => (string) $row->code,
                'sku' => (string) $row->sku,
                'quantity' => (int) $row->quantity,
            ];
        }

        return $result;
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
}
