<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Telemetry\Domain\Model\StreetSegmentStats;
use Logistics\Telemetry\Domain\ValueObject\StreetSegmentId;
use Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Model\StreetStatsRecord;

/**
 * Traduce entre el agregado StreetSegmentStats (dominio) y su fila Eloquent. Único punto que conoce ambos.
 */
final class StreetStatsMapper
{
    public function toDomain(StreetStatsRecord $record): StreetSegmentStats
    {
        $lastSampledAt = $record->last_sampled_at !== null
            ? DateTimeImmutable::createFromInterface($record->last_sampled_at)
            : null;

        return StreetSegmentStats::reconstitute(
            StreetSegmentId::fromString($record->id),
            $record->segment_key,
            $record->name,
            $this->toGeometry($record->geometry),
            $record->sample_count,
            $record->avg_speed_kph,
            $record->min_speed_kph,
            $record->total_seconds,
            $lastSampledAt,
            $this->toHistogram($record->hour_histogram),
            $this->toSpeedByHour($record->speed_by_hour),
            $this->toSpeedByDowHour($record->speed_by_dow_hour),
        );
    }

    /**
     * @return array{id: string, segment_key: string, name: string|null, geometry: list<array{lat: float, lng: float}>, sample_count: int, avg_speed_kph: float, min_speed_kph: float, total_seconds: int, last_sampled_at: DateTimeImmutable|null, hour_histogram: list<int>, speed_by_hour: list<array{samples: int, sum_speed_kph: float}>, speed_by_dow_hour: list<list<array{samples: int, sum_speed_kph: float}>>}
     */
    public function toRow(StreetSegmentStats $stats): array
    {
        return [
            'id' => $stats->id()->toString(),
            'segment_key' => $stats->segmentKey(),
            'name' => $stats->name(),
            'geometry' => $stats->geometry(),
            'sample_count' => $stats->sampleCount(),
            'avg_speed_kph' => $stats->averageSpeedKph(),
            'min_speed_kph' => $stats->minSpeedKph(),
            'total_seconds' => $stats->totalSeconds(),
            'last_sampled_at' => $stats->lastSampledAt(),
            'hour_histogram' => $stats->hourHistogram(),
            'speed_by_hour' => $stats->speedByHour(),
            'speed_by_dow_hour' => $stats->speedByDowHour(),
        ];
    }

    /**
     * Normaliza la geometría leída del JSON a `list<array{lat: float, lng: float}>`.
     *
     * @return list<array{lat: float, lng: float}>
     */
    private function toGeometry(mixed $geometry): array
    {
        if (!is_array($geometry)) {
            return [];
        }

        $points = [];
        foreach ($geometry as $point) {
            if (is_array($point) && isset($point['lat'], $point['lng']) && is_numeric($point['lat']) && is_numeric($point['lng'])) {
                $points[] = ['lat' => (float) $point['lat'], 'lng' => (float) $point['lng']];
            }
        }

        return $points;
    }

    /**
     * Normaliza el histograma leído del JSON a `list<int>`.
     *
     * @return list<int>
     */
    private function toHistogram(mixed $histogram): array
    {
        if (!is_array($histogram)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $count): int => is_numeric($count) ? (int) $count : 0,
            $histogram,
        ));
    }

    /**
     * Normaliza la velocidad-por-hora leída del JSON a `list<array{samples: int, sum_speed_kph: float}>`.
     * Columna ADITIVA: una fila previa a la migración llega null/ausente y devuelve lista vacía (el dominio
     * la completa a 24 franjas vacías).
     *
     * @return list<array{samples: int, sum_speed_kph: float}>
     */
    private function toSpeedByHour(mixed $speedByHour): array
    {
        if (!is_array($speedByHour)) {
            return [];
        }

        $buckets = [];
        foreach ($speedByHour as $bucket) {
            $samples = is_array($bucket) ? ($bucket['samples'] ?? 0) : 0;
            $sum = is_array($bucket) ? ($bucket['sum_speed_kph'] ?? 0.0) : 0.0;
            $buckets[] = [
                'samples' => is_numeric($samples) ? (int) $samples : 0,
                'sum_speed_kph' => is_numeric($sum) ? (float) $sum : 0.0,
            ];
        }

        return $buckets;
    }

    /**
     * Normaliza la velocidad por (día, hora) leída del JSON a `list<list<array{samples, sum_speed_kph}>>`.
     * Columna ADITIVA: una fila previa a la migración llega null/ausente y devuelve lista vacía (el dominio
     * la completa a 7×24 celdas vacías). Reusa `toSpeedByHour` para cada día.
     *
     * @return list<list<array{samples: int, sum_speed_kph: float}>>
     */
    private function toSpeedByDowHour(mixed $speedByDowHour): array
    {
        if (!is_array($speedByDowHour)) {
            return [];
        }

        $days = [];
        foreach ($speedByDowHour as $hours) {
            $days[] = $this->toSpeedByHour($hours);
        }

        return $days;
    }
}
