<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

/**
 * Lado de LECTURA de las liquidaciones de bodega y sus reingresos valorizados (CQRS): agrega en SQL
 * apoyado en los índices de las tablas. Devuelve primitivos; los ReadModels los envuelven.
 */
interface LiquidationQueryStore
{
    /**
     * Liquidaciones, opcionalmente acotadas a un nodo, paginadas (más recientes primero).
     *
     * @return list<array{id: string, node_id: string, reference: string, period_start: string, period_end: string, status: string, item_count: int, total_value_cents: int, currency: string, confirmed_at: ?string}>
     */
    public function liquidations(?string $nodeId = null, int $limit = 100, int $offset = 0): array;

    /**
     * Una liquidación por id, o null si no existe.
     *
     * @return array{id: string, node_id: string, reference: string, period_start: string, period_end: string, status: string, item_count: int, total_value_cents: int, currency: string, confirmed_at: ?string}|null
     */
    public function liquidation(string $liquidationId): ?array;

    /**
     * Los reingresos valorizados consumidos por una liquidación (su detalle).
     *
     * @return list<array{id: string, sku: string, quantity: int, condition_code: string, factor_bp: int, base_value_cents: int, adjusted_value_cents: int, currency: string, source_type: string, source_reference: string}>
     */
    public function reentriesForLiquidation(string $liquidationId): array;
}
