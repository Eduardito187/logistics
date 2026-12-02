<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore;

use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Domain\Contract\LiquidationQueryStore;

/**
 * Lado de LECTURA de las liquidaciones de bodega y sus reingresos valorizados. Consulta en SQL apoyada en
 * los índices de las tablas (sin cargar agregados). Devuelve primitivos; los ReadModels los envuelven.
 */
final class EloquentLiquidationQueryStore implements LiquidationQueryStore
{
    public function liquidations(?string $nodeId = null, int $limit = 100, int $offset = 0): array
    {
        $query = DB::table('warehouse_liquidations');
        if ($nodeId !== null) {
            $query->where('node_id', $nodeId);
        }

        // UUID v7 = orden temporal de alta; más recientes primero.
        $rows = $query->orderByDesc('id')->limit(max(1, $limit))->offset(max(0, $offset))->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = $this->rowToArray($row);
        }

        return $result;
    }

    public function liquidation(string $liquidationId): ?array
    {
        $row = DB::table('warehouse_liquidations')->where('id', $liquidationId)->first();

        return $row !== null ? $this->rowToArray($row) : null;
    }

    public function reentriesForLiquidation(string $liquidationId): array
    {
        $rows = DB::table('warehouse_valued_reentries')
            ->where('liquidation_id', $liquidationId)
            ->orderBy('sku')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'sku' => (string) $row->sku,
                'quantity' => (int) $row->quantity,
                'condition_code' => (string) $row->condition_code,
                'factor_bp' => (int) $row->factor_bp,
                'base_value_cents' => (int) $row->base_value_cents,
                'adjusted_value_cents' => (int) $row->adjusted_value_cents,
                'currency' => (string) $row->currency,
                'source_type' => (string) $row->source_type,
                'source_reference' => (string) $row->source_reference,
            ];
        }

        return $result;
    }

    /**
     * @return array{id: string, node_id: string, reference: string, period_start: string, period_end: string, status: string, item_count: int, total_value_cents: int, currency: string, confirmed_at: ?string}
     */
    private function rowToArray(\stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'node_id' => (string) $row->node_id,
            'reference' => (string) $row->reference,
            'period_start' => (string) $row->period_start,
            'period_end' => (string) $row->period_end,
            'status' => (string) $row->status,
            'item_count' => (int) $row->item_count,
            'total_value_cents' => (int) $row->total_value_cents,
            'currency' => (string) $row->currency,
            'confirmed_at' => $row->confirmed_at !== null ? (string) $row->confirmed_at : null,
        ];
    }
}
