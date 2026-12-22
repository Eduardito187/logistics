<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Telemetry\Domain\ValueObject\StreetSegmentId;
use Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Model\StreetStatsRecord;

/**
 * Fábrica de estadística de calles para seeders de demo y pruebas Feature.
 *
 * Genera el id como UUID v7 real (vía el id tipado del dominio) para que coincida con lo que produce el
 * repositorio en producción. No pasa por el dominio a propósito: una fábrica arma filas directamente.
 *
 * @extends Factory<StreetStatsRecord>
 */
final class StreetStatsFactory extends Factory
{
    protected $model = StreetStatsRecord::class;

    public function definition(): array
    {
        $samples = $this->faker->numberBetween(3, 50);
        $avg = $this->faker->randomFloat(2, 5, 60);
        $lat = $this->faker->randomFloat(7, -17.80, -17.30);
        $lng = $this->faker->randomFloat(7, -66.25, -66.10);

        $hour = $this->faker->numberBetween(6, 20);
        $histogram = array_fill(0, 24, 0);
        $histogram[$hour] = $samples;

        // Velocidad por hora coherente con el histograma: toda la masa de muestras cae en la misma franja,
        // con su suma de velocidades (media ≈ avg). Las demás franjas quedan vacías.
        $speedByHour = array_fill(0, 24, ['samples' => 0, 'sum_speed_kph' => 0.0]);
        $speedByHour[$hour] = ['samples' => $samples, 'sum_speed_kph' => round($avg * $samples, 4)];

        // Velocidad por (día, hora) coherente con lo anterior (C3-evo): toda la masa cae en un día y su hora.
        $dow = $this->faker->numberBetween(0, 6);
        $speedByDowHour = array_fill(0, 7, array_fill(0, 24, ['samples' => 0, 'sum_speed_kph' => 0.0]));
        $speedByDowHour[$dow][$hour] = ['samples' => $samples, 'sum_speed_kph' => round($avg * $samples, 4)];

        return [
            'id' => StreetSegmentId::generate()->toString(),
            'segment_key' => sha1($this->faker->unique()->numerify('########').'-'.$this->faker->numerify('########')),
            'name' => $this->faker->optional()->streetName(),
            'geometry' => [
                ['lat' => $lat, 'lng' => $lng],
                ['lat' => $lat + 0.0012, 'lng' => $lng + 0.0012],
            ],
            'sample_count' => $samples,
            'avg_speed_kph' => $avg,
            'min_speed_kph' => max(0.0, $avg - $this->faker->randomFloat(2, 1, 5)),
            'total_seconds' => $samples * $this->faker->numberBetween(10, 40),
            'last_sampled_at' => $this->faker->dateTimeThisMonth(),
            'hour_histogram' => $histogram,
            'speed_by_hour' => $speedByHour,
            'speed_by_dow_hour' => $speedByDowHour,
        ];
    }

    /**
     * Segmento congestionado (velocidad promedio baja).
     */
    public function congested(): self
    {
        return $this->state(fn (): array => [
            'avg_speed_kph' => $this->faker->randomFloat(2, 1, 9),
            'min_speed_kph' => $this->faker->randomFloat(2, 0, 3),
        ]);
    }
}
