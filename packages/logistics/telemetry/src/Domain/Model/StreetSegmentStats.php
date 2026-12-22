<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Telemetry\Domain\Exception\TelemetryException;
use Logistics\Telemetry\Domain\ValueObject\StreetSegmentId;

/**
 * Estadística acumulada de un segmento de calle: cuántas veces se transitó, a qué velocidad promedio y
 * mínima, cuánto tiempo total y en qué horas del día. Alimenta el mapa de calles transitadas vs libres.
 *
 * La identidad estable del tramo es `segmentKey` (hash de los nodos OSRM); el id del agregado es interno.
 * Los promedios se mantienen de forma incremental (como el rating de Carrier): no se recorre el histórico,
 * cada muestra actualiza el promedio y el mínimo in situ.
 *
 * NO emite eventos de dominio a propósito: la agregación es masiva (una traza puede aportar cientos de
 * muestras por corrida del worker) y publicar un evento por muestra inundaría el outbox sin aportar un
 * hecho de negocio accionable. Si en el futuro se necesita reaccionar a congestión, se añadiría un evento
 * acotado (p. ej. `telemetry.street_congested`), no uno por muestra.
 *
 * Además del histograma (CONTEO de muestras por hora) acumula la VELOCIDAD por franja horaria en
 * `speedByHour`: 24 entradas `{samples, sum_speed_kph}`. Estrategia elegida = MEDIA ARITMÉTICA de las
 * velocidades observadas por hora (sum/samples), la MISMA noción que el promedio global `avgSpeedKph` (media
 * incremental de las mismas muestras de velocidad). Así el factor de tráfico `avgGlobal / avgHora` compara
 * peras con peras. (Se descartó la media ponderada por distancia/segundos: habría mezclado dos definiciones
 * de "promedio" y el factor dejaría de ser coherente con `avgSpeedKph`.)
 *
 * Además de la franja solo-hora, acumula OPCIONALMENTE la velocidad por (DÍA-DE-SEMANA, hora) en
 * `speedByDowHour` (C3-evo): 7 días (0=domingo … 6=sábado, como `date('w')`) × 24 horas, cada celda
 * `{samples, sum_speed_kph}` con la MISMA media aritmética que `speedByHour`. Es ADITIVO y transparente:
 * poblarlo no cambia ninguna lectura; el estimador lo usa solo si su sub-opción está encendida y hay
 * muestras suficientes, cayendo si no al factor solo-hora. El baseline del factor sigue siendo el promedio
 * global (`avgSpeedKph`), para que el factor por (día, hora) sea coherente con el factor por hora.
 *
 * @phpstan-type HourlySpeed array{samples: int, sum_speed_kph: float}
 * @phpstan-type DowHourlySpeed list<list<HourlySpeed>>
 */
final class StreetSegmentStats extends AggregateRoot
{
    /**
     * @param list<array{lat: float, lng: float}> $geometry
     * @param list<int>                           $hourHistogram  24 enteros: muestras por hora (0–23)
     * @param list<HourlySpeed>                   $speedByHour    24 entradas: velocidad acumulada por hora (0–23)
     * @param DowHourlySpeed                      $speedByDowHour 7×24: velocidad por (día-de-semana 0–6, hora 0–23)
     */
    private function __construct(
        private readonly StreetSegmentId $id,
        private readonly string $segmentKey,
        private ?string $name,
        private array $geometry,
        private int $sampleCount,
        private float $avgSpeedKph,
        private float $minSpeedKph,
        private int $totalSeconds,
        private ?DateTimeImmutable $lastSampledAt,
        private array $hourHistogram,
        private array $speedByHour,
        private array $speedByDowHour,
    ) {}

    /**
     * Inicia la estadística de un segmento nuevo, sin muestras todavía.
     *
     * @param list<array{lat: float, lng: float}> $geometry
     */
    public static function start(
        StreetSegmentId $id,
        string $segmentKey,
        ?string $name,
        array $geometry,
    ): self {
        $segmentKey = trim($segmentKey);
        if ($segmentKey === '') {
            throw TelemetryException::because('La clave del segmento de calle no puede estar vacía.');
        }

        return new self(
            $id,
            $segmentKey,
            $name,
            array_values($geometry),
            0,
            0.0,
            0.0,
            0,
            null,
            array_fill(0, 24, 0),
            self::emptySpeedByHour(),
            self::emptySpeedByDowHour(),
        );
    }

    /**
     * Reconstituye la estadística desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * Los parámetros `$speedByHour` y `$speedByDowHour` son ADITIVOS: una fila anterior a la migración de la
     * franja correspondiente llega vacía/ausente y se normaliza a su matriz vacía (compatibilidad hacia atrás).
     *
     * @param list<array{lat: float, lng: float}> $geometry
     * @param list<int>                           $hourHistogram
     * @param list<HourlySpeed>                   $speedByHour
     * @param DowHourlySpeed                      $speedByDowHour
     */
    public static function reconstitute(
        StreetSegmentId $id,
        string $segmentKey,
        ?string $name,
        array $geometry,
        int $sampleCount,
        float $avgSpeedKph,
        float $minSpeedKph,
        int $totalSeconds,
        ?DateTimeImmutable $lastSampledAt,
        array $hourHistogram,
        array $speedByHour = [],
        array $speedByDowHour = [],
    ): self {
        return new self(
            $id,
            $segmentKey,
            $name,
            array_values($geometry),
            $sampleCount,
            $avgSpeedKph,
            $minSpeedKph,
            $totalSeconds,
            $lastSampledAt,
            self::normalizeHistogram($hourHistogram),
            self::normalizeSpeedByHour($speedByHour),
            self::normalizeSpeedByDowHour($speedByDowHour),
        );
    }

    /**
     * Acumula una muestra del tramo: recalcula el promedio y el mínimo de velocidad de forma incremental,
     * suma el tiempo y marca la hora en el histograma.
     *
     * El parámetro `$at` (momento de la muestra) es opcional para no romper la firma del contrato: cuando
     * se pasa, actualiza `lastSampledAt` (el dominio no usa reloj global; la hora se recibe por parámetro).
     *
     * `$dayOfWeek` (0=domingo … 6=sábado) también es opcional y ADITIVO: cuando se pasa, acumula además la
     * franja por (día, hora) en `speedByDowHour`; si es null (llamadores viejos), solo se toca la solo-hora.
     */
    public function addSample(float $speedKph, int $seconds, int $hour, ?DateTimeImmutable $at = null, ?int $dayOfWeek = null): void
    {
        $this->guardSample($speedKph, $hour);

        $this->minSpeedKph = $this->sampleCount === 0
            ? $speedKph
            : min($this->minSpeedKph, $speedKph);

        $this->avgSpeedKph = round(
            (($this->avgSpeedKph * $this->sampleCount) + $speedKph) / ($this->sampleCount + 1),
            2,
        );

        $this->totalSeconds += max(0, $seconds);
        // Se reconstruye la lista para que PHPStan conserve el tipo `list<int>` tras el incremento por índice.
        $histogram = $this->hourHistogram;
        $histogram[$hour]++;
        $this->hourHistogram = array_values($histogram);
        $this->accumulateHourlySpeed($speedKph, $hour);
        if ($dayOfWeek !== null) {
            $this->accumulateDowHourlySpeed($speedKph, $dayOfWeek, $hour);
        }
        $this->sampleCount++;

        if ($at !== null) {
            $this->lastSampledAt = $at;
        }
    }

    /**
     * Acumula SOLO la velocidad por hora, sin tocar el resto de contadores. Lo usa el rebuild idempotente de
     * `speed_by_hour` (comando `telemetry:streets:rebuild-hourly`), que repuebla esa franja desde los pings
     * crudos sin recontar las columnas ya consolidadas (muestras, promedio, histograma, tiempo total).
     */
    public function addHourlySpeedSample(float $speedKph, int $hour, ?int $dayOfWeek = null): void
    {
        $this->guardSample($speedKph, $hour);
        $this->accumulateHourlySpeed($speedKph, $hour);
        if ($dayOfWeek !== null) {
            $this->accumulateDowHourlySpeed($speedKph, $dayOfWeek, $hour);
        }
    }

    public function id(): StreetSegmentId
    {
        return $this->id;
    }

    public function segmentKey(): string
    {
        return $this->segmentKey;
    }

    public function name(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<array{lat: float, lng: float}>
     */
    public function geometry(): array
    {
        return $this->geometry;
    }

    public function sampleCount(): int
    {
        return $this->sampleCount;
    }

    public function averageSpeedKph(): float
    {
        return $this->avgSpeedKph;
    }

    public function minSpeedKph(): float
    {
        return $this->minSpeedKph;
    }

    public function totalSeconds(): int
    {
        return $this->totalSeconds;
    }

    public function lastSampledAt(): ?DateTimeImmutable
    {
        return $this->lastSampledAt;
    }

    /**
     * @return list<int>
     */
    public function hourHistogram(): array
    {
        return $this->hourHistogram;
    }

    /**
     * @return list<HourlySpeed>
     */
    public function speedByHour(): array
    {
        return $this->speedByHour;
    }

    /**
     * @return DowHourlySpeed
     */
    public function speedByDowHour(): array
    {
        return $this->speedByDowHour;
    }

    /**
     * Factor de tráfico del tramo para una hora: `velocidad promedio global / velocidad promedio a esa hora`.
     *
     * - `> 1`  → a esa hora se circula MÁS LENTO que el promedio (congestión): dilata la duración.
     * - `< 1`  → a esa hora se circula MÁS RÁPIDO que el promedio.
     * - `null` → la hora no tiene muestras suficientes (`< $minSamples`), o falta promedio: el llamador no
     *   debe ajustar (factor neutro 1.0). Puro: el umbral entra por parámetro (el dominio no lee config).
     */
    public function speedFactorForHour(int $hour, int $minSamples): ?float
    {
        if ($hour < 0 || $hour > 23) {
            return null;
        }

        $bucket = $this->speedByHour[$hour];
        if ($bucket['samples'] < max(1, $minSamples)) {
            return null;
        }

        $avgAtHour = $bucket['sum_speed_kph'] / $bucket['samples'];
        if ($avgAtHour <= 0.0 || $this->avgSpeedKph <= 0.0) {
            return null;
        }

        return round($this->avgSpeedKph / $avgAtHour, 4);
    }

    /**
     * Factor de tráfico del tramo para un (día-de-semana, hora): `promedio global / promedio a ese día y hora`.
     *
     * Misma semántica y mismo baseline (`avgSpeedKph`) que `speedFactorForHour`, pero afinado al día de la
     * semana (p. ej. el lunes 18 h puede ser más lento que el domingo 18 h). `null` cuando el (día, hora) no
     * tiene muestras suficientes (`< $minSamples`) o falta promedio: el llamador cae al factor solo-hora y, si
     * tampoco, al neutro 1.0. Puro: el umbral entra por parámetro (el dominio no lee config).
     */
    public function speedFactorForDowHour(int $dayOfWeek, int $hour, int $minSamples): ?float
    {
        if ($dayOfWeek < 0 || $dayOfWeek > 6 || $hour < 0 || $hour > 23) {
            return null;
        }

        $bucket = $this->speedByDowHour[$dayOfWeek][$hour];
        if ($bucket['samples'] < max(1, $minSamples)) {
            return null;
        }

        $avgAt = $bucket['sum_speed_kph'] / $bucket['samples'];
        if ($avgAt <= 0.0 || $this->avgSpeedKph <= 0.0) {
            return null;
        }

        return round($this->avgSpeedKph / $avgAt, 4);
    }

    private function guardSample(float $speedKph, int $hour): void
    {
        if ($speedKph < 0.0) {
            throw TelemetryException::because("La velocidad de la muestra no puede ser negativa: {$speedKph}");
        }
        if ($hour < 0 || $hour > 23) {
            throw TelemetryException::because("Hora fuera de rango (0–23): {$hour}");
        }
    }

    /**
     * Suma una velocidad a la franja horaria indicada (media aritmética por hora: samples++ y sum += vel).
     */
    private function accumulateHourlySpeed(float $speedKph, int $hour): void
    {
        $speedByHour = $this->speedByHour;
        $bucket = $speedByHour[$hour];
        $speedByHour[$hour] = [
            'samples' => $bucket['samples'] + 1,
            'sum_speed_kph' => round($bucket['sum_speed_kph'] + $speedKph, 4),
        ];
        $this->speedByHour = array_values($speedByHour);
    }

    /**
     * Suma una velocidad a la celda (día-de-semana, hora) de `speedByDowHour` (misma media aritmética que la
     * franja solo-hora). Guarda el día en rango 0–6; la hora ya la validó `guardSample` antes de llamar.
     */
    private function accumulateDowHourlySpeed(float $speedKph, int $dayOfWeek, int $hour): void
    {
        if ($dayOfWeek < 0 || $dayOfWeek > 6) {
            throw TelemetryException::because("Día de la semana fuera de rango (0–6): {$dayOfWeek}");
        }

        $matrix = $this->speedByDowHour;
        $day = $matrix[$dayOfWeek];
        $bucket = $day[$hour];
        $day[$hour] = [
            'samples' => $bucket['samples'] + 1,
            'sum_speed_kph' => round($bucket['sum_speed_kph'] + $speedKph, 4),
        ];
        $matrix[$dayOfWeek] = array_values($day);
        $this->speedByDowHour = array_values($matrix);
    }

    /**
     * 24 franjas horarias vacías (0–23).
     *
     * @return list<HourlySpeed>
     */
    private static function emptySpeedByHour(): array
    {
        return array_fill(0, 24, ['samples' => 0, 'sum_speed_kph' => 0.0]);
    }

    /**
     * 7 días (0–6) × 24 franjas horarias vacías. `array_fill` copia el array por valor en cada día, así que
     * las 7 matrices son independientes (mutar una no toca las demás).
     *
     * @return DowHourlySpeed
     */
    private static function emptySpeedByDowHour(): array
    {
        return array_fill(0, 7, self::emptySpeedByHour());
    }

    /**
     * Normaliza la velocidad-por-hora leída de persistencia a exactamente 24 franjas `{samples, sum_speed_kph}`.
     * Una fila previa a la migración (ausente/null/incompleta) devuelve 24 franjas vacías.
     *
     * @param  array<array-key, mixed> $speedByHour
     * @return list<HourlySpeed>
     */
    private static function normalizeSpeedByHour(array $speedByHour): array
    {
        $normalized = self::emptySpeedByHour();
        foreach ($speedByHour as $hour => $bucket) {
            if (!is_int($hour) || $hour < 0 || $hour > 23 || !is_array($bucket)) {
                continue;
            }
            $samples = $bucket['samples'] ?? 0;
            $sum = $bucket['sum_speed_kph'] ?? 0.0;
            $normalized[$hour] = [
                'samples' => is_numeric($samples) ? max(0, (int) $samples) : 0,
                'sum_speed_kph' => is_numeric($sum) ? max(0.0, (float) $sum) : 0.0,
            ];
        }

        return $normalized;
    }

    /**
     * Normaliza la velocidad por (día, hora) leída de persistencia a exactamente 7×24 celdas
     * `{samples, sum_speed_kph}`. Una fila previa a la migración (ausente/null/incompleta) devuelve la matriz
     * vacía. Reutiliza `normalizeSpeedByHour` para cada día, por lo que tolera días ausentes o desalineados.
     *
     * @param  array<array-key, mixed> $speedByDowHour
     * @return DowHourlySpeed
     */
    private static function normalizeSpeedByDowHour(array $speedByDowHour): array
    {
        $normalized = self::emptySpeedByDowHour();
        foreach ($speedByDowHour as $dow => $hours) {
            if (!is_int($dow) || $dow < 0 || $dow > 6 || !is_array($hours)) {
                continue;
            }
            $normalized[$dow] = self::normalizeSpeedByHour($hours);
        }

        return $normalized;
    }

    /**
     * Normaliza el histograma leído de persistencia a exactamente 24 enteros (0–23).
     *
     * @param  list<int> $histogram
     * @return list<int>
     */
    private static function normalizeHistogram(array $histogram): array
    {
        $normalized = array_fill(0, 24, 0);
        foreach ($histogram as $hour => $count) {
            if ($hour >= 0 && $hour <= 23) {
                $normalized[$hour] = (int) $count;
            }
        }

        return $normalized;
    }
}
