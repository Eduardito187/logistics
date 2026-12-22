<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use DateTimeImmutable;
use Logistics\Replenishment\Domain\Contract\DemandForecastStore;

/**
 * Instantánea del PRONÓSTICO DE DEMANDA de un SKU×nodo lista para persistir como read model (C2-evo). Dato
 * puro e inmutable en primitivos: lo arma la corrida de recálculo a partir del pronóstico de inventory y lo
 * consume el {@see DemandForecastStore} (upsert idempotente).
 *
 * - `avgDailyDemand`: demanda diaria estimada (unidades/día).
 * - `estimatedDemand`: demanda proyectada sobre el horizonte (SES = avg·horizonte; estacional = suma del perfil).
 * - `confidence`: 'high' | 'low' (si el pronóstico se fió del suavizado o cayó a la media por señal rala).
 * - `method`: 'ses' | 'seasonal_weekly' (el método realmente aplicado).
 * - `weeklyProfile`: demanda esperada por día de la semana ISO (1=lunes..7=domingo) cuando el método es
 *   estacional; null cuando es SES. Son primitivos (no se persiste ningún objeto de dominio serializado).
 */
final readonly class DemandForecastSnapshot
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
        public DateTimeImmutable $calculatedAt,
    ) {}
}
