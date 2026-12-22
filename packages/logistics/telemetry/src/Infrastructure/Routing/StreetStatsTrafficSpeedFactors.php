<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Infrastructure\Routing;

use Logistics\Telemetry\Domain\Contract\StreetStatsRepository;
use Logistics\Telemetry\Domain\Contract\TrafficSpeedFactors;

/**
 * Implementación del puerto de factores de tráfico leyendo el histórico de calles (`telemetry_street_stats`).
 *
 * Reutiliza el repositorio del agregado (findByKey → StreetSegmentStats) y delega el cálculo del factor al
 * propio dominio (puro, unit-testable). El umbral de muestras mínimas entra por config aquí (Infrastructure),
 * para no meter config en el dominio. Es lectura: nunca escribe.
 */
final readonly class StreetStatsTrafficSpeedFactors implements TrafficSpeedFactors
{
    public function __construct(
        private StreetStatsRepository $streets,
    ) {}

    public function speedFactorForSegment(string $segmentKey, int $hour): ?float
    {
        $stats = $this->streets->findByKey($segmentKey);
        if ($stats === null) {
            return null;
        }

        return $stats->speedFactorForHour($hour, $this->minSamples());
    }

    public function speedFactorForSegmentOnDay(string $segmentKey, int $dayOfWeek, int $hour): ?float
    {
        $stats = $this->streets->findByKey($segmentKey);
        if ($stats === null) {
            return null;
        }

        return $stats->speedFactorForDowHour($dayOfWeek, $hour, $this->minSamples());
    }

    /**
     * Umbral de muestras mínimas (config de Infrastructure, no del dominio). El mismo umbral aplica a ambas
     * franjas: al repartirse en 7 días, la celda por (día, hora) lo cumple solo en tramos bien transitados,
     * lo que degrada con gracia al factor solo-hora en el resto.
     */
    private function minSamples(): int
    {
        return (int) config('logistics-telemetry.streets.min_samples', 3);
    }
}
