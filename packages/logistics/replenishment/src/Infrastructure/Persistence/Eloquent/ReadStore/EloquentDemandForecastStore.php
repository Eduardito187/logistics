<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\ReadStore;

use Logistics\Replenishment\Domain\Contract\DemandForecastStore;
use Logistics\Replenishment\Domain\ValueObject\DemandForecastSnapshot;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\DemandForecastRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Implementación Eloquent del read model de pronóstico de demanda (C2-evo). Escribe por upsert idempotente
 * (una fila por SKU×nodo) y lee paginado con filtros, agregando en SQL (no carga la tabla en memoria) para
 * escalar a muchos SKU. No memoiza en estática (fuga bajo Octane): es un servicio sin estado.
 */
final readonly class EloquentDemandForecastStore implements DemandForecastStore
{
    public function save(DemandForecastSnapshot $snapshot): void
    {
        // firstOrNew + id propio (UUID v7) solo al crear: el PK nunca cambia al recalcular (idempotencia).
        $record = DemandForecastRecord::query()->firstOrNew([
            'sku' => $snapshot->sku,
            'node_id' => $snapshot->nodeId,
        ]);

        if (!$record->exists) {
            $record->id = Uuid::generate()->value;
        }

        $record->fill([
            'window_days' => $snapshot->windowDays,
            'horizon_days' => $snapshot->horizonDays,
            'avg_daily_demand' => $snapshot->avgDailyDemand,
            'estimated_demand' => $snapshot->estimatedDemand,
            'confidence' => $snapshot->confidence,
            'method' => $snapshot->method,
            'observed_days' => $snapshot->observedDays,
            'weekly_profile' => $snapshot->weeklyProfile,
            'calculated_at' => $snapshot->calculatedAt,
        ]);

        $record->save();
    }

    public function paginate(?string $nodeId, ?string $method, int $limit, int $offset): array
    {
        $query = $this->filtered($nodeId, $method);

        $records = $query
            ->orderByDesc('estimated_demand')
            ->orderBy('sku')
            ->limit(max(1, $limit))
            ->offset(max(0, $offset))
            ->get();

        $rows = [];
        foreach ($records as $record) {
            $rows[] = $this->toRow($record);
        }

        return $rows;
    }

    public function count(?string $nodeId, ?string $method): int
    {
        return $this->filtered($nodeId, $method)->count();
    }

    /**
     * Query base con los filtros opcionales por nodo y método, compartida por `paginate()` y `count()`.
     *
     * @return \Illuminate\Database\Eloquent\Builder<DemandForecastRecord>
     */
    private function filtered(?string $nodeId, ?string $method): \Illuminate\Database\Eloquent\Builder
    {
        $query = DemandForecastRecord::query();

        if ($nodeId !== null && $nodeId !== '') {
            $query->where('node_id', $nodeId);
        }
        if ($method !== null && $method !== '') {
            $query->where('method', $method);
        }

        return $query;
    }

    /**
     * Proyecta una fila Eloquent a primitivos (el ReadModel de Application los envuelve).
     *
     * @return array{sku: string, node_id: string, window_days: int, horizon_days: int, avg_daily_demand: float, estimated_demand: float, confidence: string, method: string, observed_days: int, weekly_profile: array<int, float>|null, calculated_at: string}
     */
    private function toRow(DemandForecastRecord $record): array
    {
        $profile = null;
        if (is_array($record->weekly_profile)) {
            $profile = [];
            foreach ($record->weekly_profile as $iso => $value) {
                $profile[(int) $iso] = (float) $value;
            }
        }

        return [
            'sku' => (string) $record->sku,
            'node_id' => (string) $record->node_id,
            'window_days' => (int) $record->window_days,
            'horizon_days' => (int) $record->horizon_days,
            'avg_daily_demand' => (float) $record->avg_daily_demand,
            'estimated_demand' => (float) $record->estimated_demand,
            'confidence' => (string) $record->confidence,
            'method' => (string) $record->method,
            'observed_days' => (int) $record->observed_days,
            'weekly_profile' => $profile,
            'calculated_at' => $record->calculated_at->toAtomString(),
        ];
    }
}
