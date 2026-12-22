<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Domain\Contract;

/**
 * Puerto de LECTURA del factor de tráfico histórico de un tramo de calle para una hora del día.
 *
 * El factor es `velocidad promedio global / velocidad promedio a esa hora` del segmento (ver
 * StreetSegmentStats::speedFactorForHour): `> 1` = más lento que el promedio a esa hora. Devuelve null cuando
 * no hay muestras suficientes para esa hora (umbral `streets.min_samples`) o falta el histórico: el llamador
 * no ajusta (factor neutro). La implementación vive en Infrastructure; hace I/O de lectura, nunca escribe.
 */
interface TrafficSpeedFactors
{
    public function speedFactorForSegment(string $segmentKey, int $hour): ?float;

    /**
     * Variante afinada al DÍA-DE-SEMANA (0=domingo … 6=sábado) además de la hora (C3-evo). Mismo criterio que
     * `speedFactorForSegment` pero sobre la celda (día, hora): devuelve null cuando esa celda no tiene muestras
     * suficientes o falta el histórico, para que el llamador caiga al factor solo-hora. No escribe.
     */
    public function speedFactorForSegmentOnDay(string $segmentKey, int $dayOfWeek, int $hour): ?float;
}
