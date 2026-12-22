<?php

declare(strict_types=1);

namespace Logistics\Inventory\Infrastructure\Persistence\Eloquent\ReadStore;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Logistics\Inventory\Domain\Contract\StockQueryStore;

/**
 * Implementación del lado de LECTURA del inventario. Agrega en SQL (sin cargar lotes en memoria) apoyada
 * en los índices `(warehouse_id, sku, owner_party_id)` y `(warehouse_id, sku, fulfillment_mode)`, para
 * escalar a millones de lotes. Devuelve primitivos; los ReadModels de Application los envuelven.
 */
final class EloquentStockQueryStore implements StockQueryStore
{
    public function onHandByOwner(
        string $warehouseId,
        string $sku,
        ?string $ownerPartyId = null,
        ?string $fulfillmentMode = null,
    ): array {
        $query = DB::table('inventory_lots')
            ->where('warehouse_id', $warehouseId)
            ->where('sku', $sku);

        if ($ownerPartyId !== null) {
            $query->where('owner_party_id', $ownerPartyId);
        }
        if ($fulfillmentMode !== null) {
            $query->where('fulfillment_mode', $fulfillmentMode);
        }

        $rows = $query
            ->groupBy('fulfillment_mode', 'owner_party_id')
            ->orderBy('fulfillment_mode')
            ->get([
                'fulfillment_mode',
                'owner_party_id',
                DB::raw('SUM(available_quantity) AS available'),
                DB::raw('SUM(reserved_quantity) AS reserved'),
                DB::raw('SUM(available_quantity + reserved_quantity) AS on_hand'),
                DB::raw('COUNT(*) AS lots'),
            ]);

        $result = [];
        foreach ($rows as $row) {
            $ownerValue = $row->owner_party_id;
            $result[] = [
                'fulfillment_mode' => (string) $row->fulfillment_mode,
                'owner_party_id' => $ownerValue !== null ? (string) $ownerValue : null,
                'available' => (int) $row->available,
                'reserved' => (int) $row->reserved,
                'on_hand' => (int) $row->on_hand,
                'lots' => (int) $row->lots,
            ];
        }

        return $result;
    }

    public function lots(
        ?string $warehouseId = null,
        ?string $sku = null,
        ?string $ownerPartyId = null,
        ?string $fulfillmentMode = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        // UUID v7 = orden temporal de ingreso; paginado por limit/offset.
        $rows = $this->filteredLots($warehouseId, $sku, $ownerPartyId, $fulfillmentMode)
            ->orderBy('id')->limit(max(1, $limit))->offset(max(0, $offset))->get();

        $result = [];
        foreach ($rows as $row) {
            $available = (int) $row->available_quantity;
            $reserved = (int) $row->reserved_quantity;
            $ownerValue = $row->owner_party_id;
            $sellerSkuRef = $row->seller_sku_ref;
            $goodsReceiptRef = $row->goods_receipt_ref;
            $expiresAt = $row->expires_at ?? null;
            $result[] = [
                'id' => (string) $row->id,
                'warehouse_id' => (string) $row->warehouse_id,
                'sku' => (string) $row->sku,
                'fulfillment_mode' => (string) $row->fulfillment_mode,
                'owner_party_id' => $ownerValue !== null ? (string) $ownerValue : null,
                'seller_sku_ref' => $sellerSkuRef !== null ? (string) $sellerSkuRef : null,
                'available_quantity' => $available,
                'reserved_quantity' => $reserved,
                'on_hand' => $available + $reserved,
                'unit_cost_cents' => (int) $row->unit_cost_cents,
                'currency' => (string) $row->currency,
                'received_at' => (string) $row->received_at,
                'expires_at' => $expiresAt !== null ? (string) $expiresAt : null,
                'goods_receipt_ref' => $goodsReceiptRef !== null ? (string) $goodsReceiptRef : null,
            ];
        }

        return $result;
    }

    public function countLots(
        ?string $warehouseId = null,
        ?string $sku = null,
        ?string $ownerPartyId = null,
        ?string $fulfillmentMode = null,
    ): int {
        return $this->filteredLots($warehouseId, $sku, $ownerPartyId, $fulfillmentMode)->count();
    }

    /**
     * Query builder con los filtros comunes de lots/countLots (sin orden ni recorte).
     */
    private function filteredLots(
        ?string $warehouseId,
        ?string $sku,
        ?string $ownerPartyId,
        ?string $fulfillmentMode,
    ): Builder {
        $query = DB::table('inventory_lots');

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }
        if ($sku !== null) {
            $query->where('sku', $sku);
        }
        if ($ownerPartyId !== null) {
            $query->where('owner_party_id', $ownerPartyId);
        }
        if ($fulfillmentMode !== null) {
            $query->where('fulfillment_mode', $fulfillmentMode);
        }

        return $query;
    }

    public function availableToPromise(
        string $warehouseId,
        string $sku,
        ?string $ownerPartyId = null,
    ): int {
        $query = DB::table('inventory_lots')
            ->where('warehouse_id', $warehouseId)
            ->where('sku', $sku);

        if ($ownerPartyId !== null) {
            $query->where('owner_party_id', $ownerPartyId);
        }

        /** @var Builder $query */
        return (int) $query->sum('available_quantity');
    }

    public function lotsForPicking(
        string $warehouseId,
        string $sku,
        string $strategy = 'fefo',
        ?string $ownerPartyId = null,
        int $limit = 100,
    ): array {
        $query = DB::table('inventory_lots')
            ->where('warehouse_id', $warehouseId)
            ->where('sku', $sku)
            ->where('available_quantity', '>', 0);

        if ($ownerPartyId !== null) {
            $query->where('owner_party_id', $ownerPartyId);
        }

        // FEFO: lo que vence primero sale primero; los lotes sin vencimiento van al final (NULLS LAST,
        // orden de Postgres). FIFO: lo que entró primero sale primero. En ambos, el id (UUID v7) desempata.
        if (strtolower($strategy) === 'fifo') {
            $query->orderBy('received_at')->orderBy('id');
        } else {
            $query->orderByRaw('expires_at ASC NULLS LAST')->orderBy('received_at')->orderBy('id');
        }

        $rows = $query->limit(max(1, $limit))->get();

        $result = [];
        foreach ($rows as $row) {
            $available = (int) $row->available_quantity;
            $reserved = (int) $row->reserved_quantity;
            $ownerValue = $row->owner_party_id;
            $sellerSkuRef = $row->seller_sku_ref;
            $goodsReceiptRef = $row->goods_receipt_ref;
            $expiresAt = $row->expires_at ?? null;
            $result[] = [
                'id' => (string) $row->id,
                'warehouse_id' => (string) $row->warehouse_id,
                'sku' => (string) $row->sku,
                'fulfillment_mode' => (string) $row->fulfillment_mode,
                'owner_party_id' => $ownerValue !== null ? (string) $ownerValue : null,
                'seller_sku_ref' => $sellerSkuRef !== null ? (string) $sellerSkuRef : null,
                'available_quantity' => $available,
                'reserved_quantity' => $reserved,
                'on_hand' => $available + $reserved,
                'unit_cost_cents' => (int) $row->unit_cost_cents,
                'currency' => (string) $row->currency,
                'received_at' => (string) $row->received_at,
                'expires_at' => $expiresAt !== null ? (string) $expiresAt : null,
                'goods_receipt_ref' => $goodsReceiptRef !== null ? (string) $goodsReceiptRef : null,
            ];
        }

        return $result;
    }

    public function logicalOnHandByWarehouse(string $warehouseId, int $limit = 1000, ?string $afterSku = null): array
    {
        // On-hand lógico por sku en el almacén, sumando TODOS los dueños (propio + consignación). Agrega en
        // SQL apoyado en el índice por (warehouse_id, sku, ...); no carga lotes en memoria.
        //
        // Paginación por KEYSET (no por limit fijo que truncaba en silencio la reconciliación): el SKU es la
        // clave de orden, así que la página siguiente filtra `sku > cursor` (usa el índice por warehouse+sku)
        // en vez de topar en `limit`. El `limit` es el TAMAÑO de página; el coordinador sigue pidiendo con el
        // último `sku` devuelto como `afterSku` hasta recibir menos de `limit` filas. Igual que
        // `physicalOnHandByNode` en warehouse (W-026/W-027).
        $query = DB::table('inventory_lots')
            ->where('warehouse_id', $warehouseId);

        if ($afterSku !== null && $afterSku !== '') {
            $query->where('sku', '>', $afterSku);
        }

        $rows = $query
            ->groupBy('sku')
            ->orderBy('sku')
            ->limit(max(1, $limit))
            ->get([
                'sku',
                DB::raw('SUM(available_quantity + reserved_quantity) AS on_hand'),
                DB::raw('SUM(reserved_quantity) AS reserved'),
                DB::raw('SUM(available_quantity) AS available'),
            ]);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'sku' => (string) $row->sku,
                'on_hand' => (int) $row->on_hand,
                'reserved' => (int) $row->reserved,
                'available' => (int) $row->available,
            ];
        }

        return $result;
    }

    public function velocity(
        ?string $warehouseId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $limit = 500,
    ): array {
        // Salidas reales = movimientos de tipo 'picked' (la mercadería dejó el almacén) en el rango.
        $query = DB::table('inventory_movements')
            ->where('movement_type', 'picked')
            ->where('occurred_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('occurred_at', '<=', $to->format('Y-m-d H:i:s'));

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        $rows = $query
            ->groupBy('sku')
            ->orderByRaw('SUM(quantity) DESC')
            ->limit(max(1, $limit))
            ->get([
                'sku',
                DB::raw('SUM(quantity) AS outflow_qty'),
                DB::raw('COUNT(*) AS movements'),
            ]);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'sku' => (string) $row->sku,
                'outflow_qty' => (int) $row->outflow_qty,
                'movements' => (int) $row->movements,
            ];
        }

        return $result;
    }

    public function dailyOutflow(
        string $sku,
        ?string $warehouseId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        // Serie diaria de salidas reales ('picked') de un SKU: un bucket por día. El literal de date_trunc es
        // fijo (sin concatenar variables → seguro para PHPStan); el rango y el sku van por bindings. Se apoya
        // en el índice (sku, occurred_at).
        $query = DB::table('inventory_movements')
            ->where('movement_type', 'picked')
            ->where('sku', $sku)
            ->where('occurred_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('occurred_at', '<=', $to->format('Y-m-d H:i:s'));

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        $rows = $query
            ->groupByRaw("date_trunc('day', occurred_at)")
            ->orderByRaw("date_trunc('day', occurred_at) ASC")
            ->get([
                DB::raw("date_trunc('day', occurred_at) AS day"),
                DB::raw('SUM(quantity) AS qty'),
            ]);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'day' => (string) $row->day,
                'qty' => (int) $row->qty,
            ];
        }

        return $result;
    }

    public function inventorySummary(?string $warehouseId = null): array
    {
        $query = DB::table('inventory_lots');

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        // Una sola query agregada (sin cargar lotes en memoria): on-hand = disponible + reservado; el valor
        // es SUM(on_hand * costo unitario) en centavos. La moneda representativa sale con MAX(currency) (el
        // inventario es monomoneda en datos reales). COALESCE evita null cuando no hay lotes.
        /** @var \stdClass|null $row */
        $row = $query->first([
            DB::raw('COUNT(DISTINCT sku) AS skus'),
            DB::raw('COALESCE(SUM(available_quantity + reserved_quantity), 0) AS on_hand'),
            DB::raw('COALESCE(SUM(reserved_quantity), 0) AS reserved'),
            DB::raw('COALESCE(SUM(available_quantity), 0) AS available'),
            DB::raw('COALESCE(SUM((available_quantity + reserved_quantity) * unit_cost_cents), 0) AS value_cents'),
            DB::raw('MAX(currency) AS currency'),
        ]);

        if ($row === null) {
            return ['skus' => 0, 'on_hand' => 0, 'reserved' => 0, 'available' => 0, 'value_cents' => 0, 'currency' => 'BOB'];
        }

        $currency = $row->currency;

        return [
            'skus' => (int) $row->skus,
            'on_hand' => (int) $row->on_hand,
            'reserved' => (int) $row->reserved,
            'available' => (int) $row->available,
            'value_cents' => (int) $row->value_cents,
            'currency' => $currency !== null && (string) $currency !== '' ? (string) $currency : 'BOB',
        ];
    }
}
