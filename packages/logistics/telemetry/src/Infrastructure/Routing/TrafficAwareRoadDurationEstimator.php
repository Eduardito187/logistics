<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Infrastructure\Routing;

use DateTimeZone;
use Illuminate\Support\Facades\Http;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Telemetry\Domain\Contract\RoadDurationEstimator;
use Logistics\Telemetry\Domain\Contract\TrafficSpeedFactors;
use Logistics\Telemetry\Domain\ValueObject\GeoPoint;
use Throwable;

/**
 * Duraciones viales CONSCIENTES DE TRÁFICO (Track C / C3): OSRM da la duración del perfil vial (sin tráfico
 * en vivo) y este estimador la AJUSTA con el histórico propio de velocidades por calle y hora (100% in-house
 * sobre OSRM/OSM, sin servicios pagos; ADR 013).
 *
 * Pide a OSRM las anotaciones por sub-tramo (`annotations=nodes,duration`): reconstruye cada par de nodos OSM
 * consecutivos y arma su `segment_key = sha1(nodeA.'-'.nodeB)` IDÉNTICO al del map-matcher (OsrmMapMatcher),
 * busca el factor histórico del tramo para la hora actual y dilata/encoge la duración de cada sub-tramo:
 * `duration_ajustada = Σ sub_duracion × factor(tramo, hora)`. La distancia física no se toca (el tráfico no
 * cambia los metros). Sin dato suficiente para un tramo, factor neutro 1.0.
 *
 * Fail-open, igual que OsrmRoadDurationEstimator: sin host, con pocos/ muchos waypoints, o ante error de OSRM
 * devuelve null (el llamador cae al respaldo en línea recta); si un leg no trae anotaciones usa su duración
 * plana de OSRM. SOLO corre desde el comando programado `telemetry:refresh-etas`, nunca en un request.
 *
 * No es `readonly`: memoiza los factores por tramo DENTRO de la llamada (propiedad de INSTANCIA, nunca
 * estática: una estática fugaría entre requests bajo Octane). El binding es `bind` (instancia nueva por
 * resolución), así el caché vive lo que vive el cálculo de un vehículo.
 */
final class TrafficAwareRoadDurationEstimator implements RoadDurationEstimator
{
    /** Tope de puntos por consulta (límite por defecto del servidor OSRM). */
    private const int MAX_WAYPOINTS = 100;

    /** @var array<string, float> caché de factores ya resueltos (clave "hora:segmentKey"), por instancia */
    private array $factorCache = [];

    public function __construct(
        private readonly TrafficSpeedFactors $factors,
        private readonly Clock $clock,
    ) {}

    public function legs(array $waypoints): ?array
    {
        $host = rtrim((string) config('logistics-telemetry.eta.osrm_host', ''), '/');
        if ($host === '' || count($waypoints) < 2 || count($waypoints) > self::MAX_WAYPOINTS) {
            return null;
        }

        $hour = $this->currentHour();
        // Sub-opción C3-evo: este estimador solo se bindea con el tráfico encendido (ver provider), así que
        // basta con la sub-opción `dow_aware`. Apagada → `$dayOfWeek` null → comportamiento solo-hora (C3).
        $dayOfWeek = (bool) config('logistics-telemetry.eta.dow_aware', false)
            ? $this->currentDayOfWeek()
            : null;

        $coordinates = implode(';', array_map(
            static fn (GeoPoint $p): string => sprintf('%.6F,%.6F', $p->lng, $p->lat),
            $waypoints,
        ));

        try {
            $response = Http::timeout((int) config('logistics-telemetry.eta.osrm_timeout', 5))
                ->acceptJson()
                ->get("{$host}/route/v1/driving/{$coordinates}", [
                    'overview' => 'full',
                    'annotations' => 'nodes,duration',
                    'steps' => 'false',
                ]);

            if (!$response->successful()) {
                return null;
            }

            $legs = $response->json('routes.0.legs');
        } catch (Throwable) {
            return null;
        }

        if (!is_array($legs) || count($legs) !== count($waypoints) - 1) {
            return null;
        }

        $result = [];
        foreach ($legs as $leg) {
            $adjusted = $this->adjustLeg($leg, $hour, $dayOfWeek);
            if ($adjusted === null) {
                return null;
            }
            $result[] = $adjusted;
        }

        return $result;
    }

    /**
     * Ajusta un leg de OSRM. Si trae anotaciones por sub-tramo alineadas, dilata su duración tramo a tramo con
     * el factor histórico; si no, usa la duración/distancia plana del leg (comportamiento OSRM base). Devuelve
     * null solo si faltan hasta los campos base del leg (dispara el fail-open de la llamada completa).
     *
     * @param  mixed                                            $leg
     * @return array{distance_m: float, duration_s: float}|null
     */
    private function adjustLeg(mixed $leg, int $hour, ?int $dayOfWeek): ?array
    {
        if (!is_array($leg) || !is_numeric($leg['distance'] ?? null) || !is_numeric($leg['duration'] ?? null)) {
            return null;
        }

        $distanceM = (float) $leg['distance'];
        $baseDuration = (float) $leg['duration'];

        $annotation = $leg['annotation'] ?? null;
        $nodes = is_array($annotation) ? ($annotation['nodes'] ?? null) : null;
        $durations = is_array($annotation) ? ($annotation['duration'] ?? null) : null;

        // Sin anotaciones utilizables: duración plana de OSRM (sin ajuste de tráfico).
        if (!is_array($nodes) || !is_array($durations)) {
            return ['distance_m' => $distanceM, 'duration_s' => $baseDuration];
        }

        $nodes = array_values($nodes);
        $durations = array_values($durations);
        // Una duración por arista: tantas como pares de nodos consecutivos. Si no cuadra, duración plana.
        if (count($nodes) < 2 || count($durations) !== count($nodes) - 1) {
            return ['distance_m' => $distanceM, 'duration_s' => $baseDuration];
        }

        $adjusted = 0.0;
        $edges = count($durations);
        for ($i = 0; $i < $edges; $i++) {
            $nodeA = $nodes[$i];
            $nodeB = $nodes[$i + 1];
            $subDuration = $durations[$i];
            if (!is_numeric($nodeA) || !is_numeric($nodeB) || !is_numeric($subDuration)) {
                // Sub-tramo ilegible: se cae a la duración plana del leg entero (no se inventa).
                return ['distance_m' => $distanceM, 'duration_s' => $baseDuration];
            }

            $segmentKey = sha1(((int) $nodeA).'-'.((int) $nodeB));
            $adjusted += max(0.0, (float) $subDuration) * $this->factorFor($segmentKey, $hour, $dayOfWeek);
        }

        return ['distance_m' => $distanceM, 'duration_s' => round($adjusted, 2)];
    }

    /**
     * Factor de tráfico del tramo (clampeado a un rango sano) con memoización por instancia. 1.0 = sin ajuste.
     *
     * Cuando `$dayOfWeek` no es null (sub-opción C3-evo on) intenta primero el factor por (día, hora); si esa
     * celda no tiene muestras suficientes cae al factor solo-hora; si tampoco, al neutro 1.0. Con `$dayOfWeek`
     * null conserva el comportamiento solo-hora (C3). La clave de caché incluye el día solo cuando aplica.
     */
    private function factorFor(string $segmentKey, int $hour, ?int $dayOfWeek): float
    {
        $cacheKey = ($dayOfWeek !== null ? $dayOfWeek.':' : '').$hour.':'.$segmentKey;
        if (array_key_exists($cacheKey, $this->factorCache)) {
            return $this->factorCache[$cacheKey];
        }

        $factor = ($dayOfWeek !== null
            ? $this->factors->speedFactorForSegmentOnDay($segmentKey, $dayOfWeek, $hour)
            : null)
            ?? $this->factors->speedFactorForSegment($segmentKey, $hour)
            ?? 1.0;

        $max = max(1.0, (float) config('logistics-telemetry.eta.traffic_factor_max', 3.0));
        $clamped = max(0.5, min($max, $factor));

        return $this->factorCache[$cacheKey] = $clamped;
    }

    /**
     * Hora del día (0–23) en la zona horaria operativa (la del horario laboral), para alinear con la hora con
     * que el map-matcher guarda las muestras del histórico.
     */
    private function currentHour(): int
    {
        $timezone = (string) config('logistics-telemetry.working_hours.timezone', 'America/La_Paz');

        return (int) $this->clock->now()->setTimezone(new DateTimeZone($timezone))->format('G');
    }

    /**
     * Día de la semana (0=domingo … 6=sábado) en la zona horaria operativa, alineado con la convención
     * `date('w')` que usa el map-matcher para guardar la franja por (día, hora).
     */
    private function currentDayOfWeek(): int
    {
        $timezone = (string) config('logistics-telemetry.working_hours.timezone', 'America/La_Paz');

        return (int) $this->clock->now()->setTimezone(new DateTimeZone($timezone))->format('w');
    }
}
