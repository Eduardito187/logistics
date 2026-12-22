<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\ReadModel;

/**
 * Proyección del READ MODEL de pronóstico de demanda (C2-evo) para el admin: demanda diaria estimada y
 * proyectada sobre el horizonte, confianza, método y frescura del cálculo. Primitivos: no expone dominio.
 *
 * `weeklyProfile` trae la demanda esperada por día de la semana ISO (1=lunes..7=domingo) cuando el método es
 * estacional; null cuando es SES simple.
 */
final readonly class DemandForecastView
{
    /**
     * @param array<int, float>|null $weeklyProfile demanda esperada por día de la semana ISO (1..7); null para SES
     */
    public function __construct(
        public string $sku,
        public string $nodeId,
        public int $windowDays,
        public int $horizonDays,
        public float $avgDailyDemand,
        public float $estimatedDemand,
        public string $confidence,
        public string $method,
        public int $observedDays,
        public ?array $weeklyProfile,
        public string $calculatedAt,
    ) {}

    /**
     * @param array{sku: string, node_id: string, window_days: int, horizon_days: int, avg_daily_demand: float, estimated_demand: float, confidence: string, method: string, observed_days: int, weekly_profile: array<int, float>|null, calculated_at: string} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            sku: $row['sku'],
            nodeId: $row['node_id'],
            windowDays: $row['window_days'],
            horizonDays: $row['horizon_days'],
            avgDailyDemand: $row['avg_daily_demand'],
            estimatedDemand: $row['estimated_demand'],
            confidence: $row['confidence'],
            method: $row['method'],
            observedDays: $row['observed_days'],
            weeklyProfile: $row['weekly_profile'],
            calculatedAt: $row['calculated_at'],
        );
    }

    /**
     * @return array{sku: string, node_id: string, window_days: int, horizon_days: int, avg_daily_demand: float, estimated_demand: float, confidence: string, method: string, observed_days: int, weekly_profile: array<int, float>|null, calculated_at: string}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'node_id' => $this->nodeId,
            'window_days' => $this->windowDays,
            'horizon_days' => $this->horizonDays,
            'avg_daily_demand' => $this->avgDailyDemand,
            'estimated_demand' => $this->estimatedDemand,
            'confidence' => $this->confidence,
            'method' => $this->method,
            'observed_days' => $this->observedDays,
            'weekly_profile' => $this->weeklyProfile,
            'calculated_at' => $this->calculatedAt,
        ];
    }
}
