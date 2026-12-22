<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Contract;

use Logistics\Replenishment\Domain\ValueObject\DemandForecastSnapshot;

/**
 * Puerto del READ MODEL de pronóstico de demanda (C2-evo): persiste el pronóstico ya calculado (lado escritura
 * de la proyección) y lo lee paginado para el admin (lado lectura). La implementación vive en Infrastructure
 * (Eloquent). Las lecturas devuelven arrays primitivos; los ReadModels de Application los envuelven.
 */
interface DemandForecastStore
{
    /**
     * Upsert IDEMPOTENTE por (sku, node_id): recalcular pisa la fila anterior del mismo SKU y nodo. Así la
     * corrida de recálculo se puede repetir sin acumular filas ni duplicar.
     */
    public function save(DemandForecastSnapshot $snapshot): void;

    /**
     * Listado paginado del read model, filtrable por nodo y método; orden por demanda estimada desc y luego SKU.
     * Baja LIMIT/OFFSET a SQL (no carga toda la tabla en memoria).
     *
     * @return list<array{sku: string, node_id: string, window_days: int, horizon_days: int, avg_daily_demand: float, estimated_demand: float, confidence: string, method: string, observed_days: int, weekly_profile: array<int, float>|null, calculated_at: string}>
     */
    public function paginate(?string $nodeId, ?string $method, int $limit, int $offset): array;

    /**
     * Cuenta las filas con los MISMOS filtros que `paginate()`, para el total de la paginación.
     */
    public function count(?string $nodeId, ?string $method): int;
}
