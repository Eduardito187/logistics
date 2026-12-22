<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Application\Command\RebuildHourlySpeed;

use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Telemetry\Domain\Contract\MapMatcher;
use Logistics\Telemetry\Domain\Contract\PingRepository;
use Logistics\Telemetry\Domain\Contract\StreetStatsRepository;
use Logistics\Telemetry\Domain\Model\VehiclePing;

/**
 * Reconstruye, de forma IDEMPOTENTE, la velocidad-por-hora (`speed_by_hour`) del histórico de calles.
 *
 * 1) Limpia `speed_by_hour` Y `speed_by_dow_hour` en todos los segmentos (resetHourlySpeed) para que el replay
 *    no doble-cuente ninguna franja.
 * 2) Por cada día de la ventana (ayer hacia atrás), parte los pings de cada vehículo en trazas, las mapea a
 *    segmentos con OSRM (mismo map-matcher que el agregado diario) y suma la velocidad a AMBAS franjas del
 *    segmento (solo-hora y por día-de-semana+hora), vía `addHourlySpeedSample`. No crea segmentos nuevos: solo
 *    repuebla las franjas de los que ya tienen estadística consolidada (un segmento sin promedio no produce
 *    factor útil igual).
 *
 * Replica a propósito la partición en trazas del agregado diario en vez de reusarlo: aquel acumula TODAS las
 * columnas (doble-contaría), este toca solo las franjas de velocidad (`speed_by_hour` y `speed_by_dow_hour`).
 * Es I/O pesado en segundo plano, nunca un request.
 *
 * @implements CommandHandler<RebuildHourlySpeed>
 */
final readonly class RebuildHourlySpeedHandler implements CommandHandler
{
    /** Hueco temporal (segundos) que corta una traza en dos (idéntico al agregado diario). */
    private const TRACE_GAP_SECONDS = 600;

    /** Tope de puntos por traza (idéntico al agregado diario: límite de /match de OSRM). */
    private const MAX_TRACE_POINTS = 100;

    public function __construct(
        private PingRepository $pings,
        private MapMatcher $matcher,
        private StreetStatsRepository $streets,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RebuildHourlySpeed);

        $this->streets->resetHourlySpeed();

        $today = $this->clock->now()->setTime(0, 0);
        $days = max(1, $command->days);

        for ($offset = $days; $offset >= 1; $offset--) {
            $day = $today->modify("-{$offset} day");
            $from = $day;
            $to = $day->modify('+1 day')->modify('-1 second');

            foreach ($this->pings->allVehicleIdsWithPingsOn($day) as $vehicleId) {
                $pings = $this->pings->track($vehicleId, $from, $to);
                foreach ($this->traces($pings) as $trace) {
                    $this->rebuildTrace($trace);
                }
            }
        }
    }

    /**
     * Mapea una traza a segmentos y suma SOLO la velocidad por hora de los segmentos ya consolidados.
     *
     * @param list<VehiclePing> $trace
     */
    private function rebuildTrace(array $trace): void
    {
        if (count($trace) < 2) {
            return;
        }

        $points = [];
        $timestamps = [];
        foreach ($trace as $ping) {
            $points[] = $ping->point();
            $timestamps[] = $ping->recordedAt()->getTimestamp();
        }

        foreach ($this->matcher->match($points, $timestamps) as $segment) {
            $stats = $this->streets->findByKey($segment->segmentKey);
            if ($stats === null) {
                continue;
            }

            // El mismo replay repuebla ambas franjas: solo-hora y por (día, hora) (C3-evo). Aditivo.
            $stats->addHourlySpeedSample($segment->speedKph, $segment->hour, $segment->dayOfWeek);
            $this->streets->save($stats);
        }
    }

    /**
     * Parte los pings de un vehículo en trazas contiguas (misma regla que el agregado diario).
     *
     * @param  list<VehiclePing>       $pings
     * @return list<list<VehiclePing>>
     */
    private function traces(array $pings): array
    {
        usort(
            $pings,
            static fn (VehiclePing $a, VehiclePing $b): int => $a->recordedAt() <=> $b->recordedAt(),
        );

        /** @var list<list<VehiclePing>> $traces */
        $traces = [];
        /** @var list<VehiclePing> $current */
        $current = [];
        $previous = null;

        foreach ($pings as $ping) {
            if ($previous instanceof VehiclePing) {
                $gap = $ping->recordedAt()->getTimestamp() - $previous->recordedAt()->getTimestamp();
                if ($gap > self::TRACE_GAP_SECONDS || count($current) >= self::MAX_TRACE_POINTS) {
                    if (count($current) >= 2) {
                        $traces[] = $current;
                    }
                    $current = [];
                }
            }

            $current[] = $ping;
            $previous = $ping;
        }

        if (count($current) >= 2) {
            $traces[] = $current;
        }

        return $traces;
    }
}
