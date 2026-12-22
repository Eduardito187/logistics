<?php

declare(strict_types=1);

namespace Logistics\Inventory\Domain\Service;

use DateInterval;
use DateTimeImmutable;
use Logistics\Inventory\Domain\ValueObject\DemandForecast;

/**
 * PRONÓSTICO DE DEMANDA (C2): servicio de dominio PURO (sin Laravel ni I/O) que estima la demanda diaria de
 * un SKU a partir de su serie diaria de salidas reales ('picked'). Determinista: mismas entradas → misma
 * salida.
 *
 * Algoritmo — SUAVIZADO EXPONENCIAL SIMPLE (SES):
 *   1. Densifica la serie: entre `from` y `to` (por día, inclusivo) todo día sin salida cuenta como 0, para
 *      que los huecos pesen en el promedio (no vender un día ES demanda 0, no "dato faltante").
 *   2. Recorre la serie densificada aplicando  `nivel_t = α · x_t + (1 − α) · nivel_{t−1}`, con `nivel_0 = x_0`
 *      (primer día). `α` (alpha, 0 < α ≤ 1, default 0.3) pondera lo reciente: mayor α = más reactivo al último
 *      dato; menor α = más suave. El `nivel` final es la demanda diaria suavizada.
 *   3. CONFIANZA / fallback: si hay POCOS días con salida (< `minObservedDays`, default 7) la señal es rala y
 *      el SES es inestable, así que `avgDailyDemand` cae a la MEDIA SIMPLE del rango densificado
 *      (total salido ÷ días del rango). Con suficientes días observados se usa el nivel suavizado.
 *
 * `observedDays` (días con salida > 0) viaja en el resultado como señal de confianza para el consumidor.
 */
final readonly class DemandForecaster
{
    /** Alpha por defecto del suavizado: pondera moderadamente lo reciente sin sobrerreaccionar. */
    public const DEFAULT_ALPHA = 0.3;

    /** Mínimo de días con salida para fiarse del SES; por debajo, se cae a la media simple (baja confianza). */
    public const DEFAULT_MIN_OBSERVED_DAYS = 7;

    /** Método base: suavizado exponencial simple (SES). */
    public const METHOD_SES = 'ses';

    /** Método con estacionalidad semanal aditiva superpuesta al SES (C2-evo). */
    public const METHOD_SEASONAL_WEEKLY = 'seasonal_weekly';

    /**
     * Semanas COMPLETAS mínimas de historia para fiarse de la estacionalidad semanal; por debajo cae a SES.
     * Con menos de unas pocas semanas el perfil por día de la semana es ruido (no hay repetición que estimar).
     */
    public const DEFAULT_MIN_SEASON_WEEKS = 3;

    /**
     * Calcula el pronóstico a partir de la serie diaria cruda (días sin salida pueden faltar: se densifican a 0).
     *
     * @param list<array{day: string, qty: int}> $dailySeries filas `{day, qty}` del read store (orden libre)
     */
    public function forecast(
        array $dailySeries,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        float $alpha = self::DEFAULT_ALPHA,
        int $minObservedDays = self::DEFAULT_MIN_OBSERVED_DAYS,
    ): DemandForecast {
        // Alpha fuera de (0,1] no tiene sentido para SES: se acota al rango por defensa (determinismo).
        if ($alpha <= 0.0 || $alpha > 1.0) {
            $alpha = self::DEFAULT_ALPHA;
        }

        [$dense] = $this->densify($dailySeries, $from, $to);

        $rangeDays = count($dense);
        $total = array_sum($dense);

        $observedDays = 0;
        foreach ($dense as $qty) {
            if ($qty > 0) {
                $observedDays++;
            }
        }

        // SES sobre la serie densificada. Con serie vacía el nivel es 0.
        $level = 0.0;
        $first = true;
        foreach ($dense as $qty) {
            if ($first) {
                $level = (float) $qty;
                $first = false;

                continue;
            }
            $level = $alpha * (float) $qty + (1.0 - $alpha) * $level;
        }

        // Media simple del rango densificado (fallback de baja confianza). Rango nunca es 0 (from ≤ to).
        $simpleMean = $rangeDays > 0 ? $total / $rangeDays : 0.0;

        // Suficientes días con salida → nivel suavizado; si no, media simple (baja confianza).
        $avgDailyDemand = $observedDays >= $minObservedDays ? $level : $simpleMean;

        return new DemandForecast(
            avgDailyDemand: $avgDailyDemand,
            smoothedLevel: $level,
            observedDays: $observedDays,
            totalObserved: (int) $total,
        );
    }

    /**
     * PRONÓSTICO con ESTACIONALIDAD SEMANAL (C2-evo): sobre el nivel del suavizado exponencial (SES) superpone
     * un perfil ADITIVO por día de la semana (período 7). Para cada día de la semana (ISO 1=lunes..7=domingo)
     * el factor es la desviación de su media respecto a la media global de la serie densificada
     * (`factor_d = media(día d) − media global`); así los 7 factores suman ~0 y, sobre un horizonte de semanas
     * completas, el pronóstico coincide con el SES: la estacionalidad solo REDISTRIBUYE la demanda dentro de la
     * semana (picos/valles de fin de semana, etc.). Es determinista y barato.
     *
     * FALLBACK AUTOMÁTICO al SES simple ({@see forecast()}) si hay pocas semanas completas (< `$minWeeks`) o
     * pocos días con salida (< `$minObservedDays`): con señal rala el perfil semanal sería ruido. En ese caso
     * devuelve el resultado SES tal cual (método 'ses'), de modo que activar la estacionalidad nunca empeora.
     *
     * @param list<array{day: string, qty: int}> $dailySeries filas `{day, qty}` del read store (orden libre)
     */
    public function forecastWeeklySeasonal(
        array $dailySeries,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        float $alpha = self::DEFAULT_ALPHA,
        int $minObservedDays = self::DEFAULT_MIN_OBSERVED_DAYS,
        int $minWeeks = self::DEFAULT_MIN_SEASON_WEEKS,
    ): DemandForecast {
        // Base: el SES simple de siempre (nivel suavizado, días observados). Reusa toda la lógica probada.
        $base = $this->forecast($dailySeries, $from, $to, $alpha, $minObservedDays);

        [$dense, $start] = $this->densify($dailySeries, $from, $to);
        $rangeDays = count($dense);
        $fullWeeks = intdiv($rangeDays, 7);

        // Señal insuficiente para una estacionalidad confiable → SES simple (fallback de riesgo cero).
        if ($fullWeeks < $minWeeks || $base->observedDays < $minObservedDays) {
            return $base;
        }

        // Medias por día de la semana (ISO 1..7) y media global de la serie densificada.
        $sumByWeekday = array_fill(1, 7, 0.0);
        $countByWeekday = array_fill(1, 7, 0);
        $total = 0.0;
        $step = new DateInterval('P1D');
        $cursor = $start;
        foreach ($dense as $qty) {
            $iso = (int) $cursor->format('N'); // 1=lunes .. 7=domingo
            $sumByWeekday[$iso] += (float) $qty;
            $countByWeekday[$iso]++;
            $total += (float) $qty;
            $cursor = $cursor->add($step);
        }
        $globalMean = $rangeDays > 0 ? $total / $rangeDays : 0.0;

        // Factor aditivo por día de la semana = su media − media global (desvío; suman ~0 en la semana).
        $weeklyFactors = [];
        for ($iso = 1; $iso <= 7; $iso++) {
            $weekdayMean = $countByWeekday[$iso] > 0 ? $sumByWeekday[$iso] / $countByWeekday[$iso] : $globalMean;
            $weeklyFactors[$iso] = $weekdayMean - $globalMean;
        }

        return new DemandForecast(
            avgDailyDemand: $base->avgDailyDemand,
            smoothedLevel: $base->smoothedLevel,
            observedDays: $base->observedDays,
            totalObserved: $base->totalObserved,
            method: self::METHOD_SEASONAL_WEEKLY,
            weeklyFactors: $weeklyFactors,
        );
    }

    /**
     * Densifica la serie entre `from`..`to` (por día, inclusive): indexa por fecha (Y-m-d; el `day` puede venir
     * como timestamp de `date_trunc`) y rellena 0 los días sin salida, para que los huecos pesen en el promedio
     * (no vender un día ES demanda 0). Devuelve la lista de cantidades por día en orden ascendente y la fecha de
     * inicio del rango (para mapear posición→fecha→día de la semana en la estacionalidad).
     *
     * @param  list<array{day: string, qty: int}>        $dailySeries
     * @return array{0: list<int>, 1: DateTimeImmutable}
     */
    private function densify(array $dailySeries, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $byDay = [];
        foreach ($dailySeries as $point) {
            $key = substr($point['day'], 0, 10);
            $byDay[$key] = ($byDay[$key] ?? 0) + $point['qty'];
        }

        $start = $from->setTime(0, 0, 0);
        $end = $to->setTime(0, 0, 0);
        $step = new DateInterval('P1D');

        $dense = [];
        $cursor = $start;
        while ($cursor <= $end) {
            $dense[] = $byDay[$cursor->format('Y-m-d')] ?? 0;
            $cursor = $cursor->add($step);
        }

        return [$dense, $start];
    }
}
