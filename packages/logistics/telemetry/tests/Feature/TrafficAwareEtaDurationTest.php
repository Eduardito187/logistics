<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Telemetry\Domain\ValueObject\GeoPoint;
use Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Model\StreetStatsRecord;
use Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Repository\EloquentStreetStatsRepository;
use Logistics\Telemetry\Infrastructure\Routing\StreetStatsTrafficSpeedFactors;
use Logistics\Telemetry\Infrastructure\Routing\TrafficAwareRoadDurationEstimator;

/**
 * ETA con TRÁFICO (Track C / C3): el estimador vial consciente de tráfico (TrafficAwareRoadDurationEstimator)
 * pide a OSRM `route` con `annotations=nodes,duration`, reconstruye los segment_key por nodos OSM y DILATA la
 * duración de cada sub-tramo con el histórico de velocidades por calle y hora. Patrón del brief: NUNCA HTTP
 * real; Http::fake devuelve la forma de /route que el adaptador espera. Reloj fijo a las 14:00 UTC para que la
 * hora coincida con la franja sembrada. Corre contra logistics_test (siembra StreetStatsRecord); skip sin PG.
 */
beforeEach(function (): void {
    config()->set('logistics-telemetry.eta.osrm_host', 'http://osrm.test');
    config()->set('logistics-telemetry.eta.osrm_timeout', 5);
    config()->set('logistics-telemetry.eta.traffic_factor_max', 3.0);
    config()->set('logistics-telemetry.streets.min_samples', 3);
    // Hora local = la de la muestra sembrada: zona UTC para que las 14:00 UTC del reloj sean la franja 14.
    config()->set('logistics-telemetry.working_hours.timezone', 'UTC');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Reloj fijo a las 14:00 UTC (franja 14).
 */
function fixedClockAt14(): Clock
{
    return new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-10-13T14:00:00+00:00');
        }
    };
}

function trafficAwareEstimator(): TrafficAwareRoadDurationEstimator
{
    return new TrafficAwareRoadDurationEstimator(
        new StreetStatsTrafficSpeedFactors(new EloquentStreetStatsRepository),
        fixedClockAt14(),
    );
}

/**
 * Respuesta /route de OSRM con un leg (2 waypoints → 1 leg): tres nodos → dos sub-tramos, con duración plana
 * 40 s + 60 s = 100 s y 1000 m. Las claves de los sub-tramos son sha1('111-222') y sha1('222-333').
 *
 * @return array<string, mixed>
 */
function fakeOsrmRouteBody(): array
{
    return [
        'routes' => [
            [
                'legs' => [
                    [
                        'distance' => 1000.0,
                        'duration' => 100.0,
                        'annotation' => [
                            'nodes' => [111, 222, 333],
                            'duration' => [40.0, 60.0],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

function twoWaypoints(): array
{
    return [GeoPoint::of(-16.500, -68.150), GeoPoint::of(-16.510, -68.160)];
}

it('dilata la duración del sub-tramo con histórico lento a esa hora', function (): void {
    Http::fake(['*' => Http::response(fakeOsrmRouteBody(), 200)]);

    // Segmento 111-222 lento a la hora 14: promedio global 20 km/h, a la hora 14 = 10 km/h → factor 2.0.
    $histogram = array_fill(0, 24, 0);
    $histogram[14] = 5;
    $speedByHour = array_fill(0, 24, ['samples' => 0, 'sum_speed_kph' => 0.0]);
    $speedByHour[14] = ['samples' => 5, 'sum_speed_kph' => 50.0];

    StreetStatsRecord::factory()->create([
        'segment_key' => sha1('111-222'),
        'sample_count' => 5,
        'avg_speed_kph' => 20.0,
        'min_speed_kph' => 8.0,
        'hour_histogram' => $histogram,
        'speed_by_hour' => $speedByHour,
    ]);
    // El segmento 222-333 no tiene histórico → factor neutro 1.0.

    $legs = trafficAwareEstimator()->legs(twoWaypoints());

    // duración = 40*2.0 (lento) + 60*1.0 (neutro) = 140; distancia física intacta.
    expect($legs)->toHaveCount(1)
        ->and($legs[0]['duration_s'])->toBe(140.0)
        ->and($legs[0]['distance_m'])->toBe(1000.0);
});

it('clampea el factor al tope configurado (no dispara ETAs absurdas)', function (): void {
    Http::fake(['*' => Http::response(fakeOsrmRouteBody(), 200)]);
    config()->set('logistics-telemetry.eta.traffic_factor_max', 1.5);

    // Factor crudo 20/4 = 5.0, pero el tope es 1.5.
    $histogram = array_fill(0, 24, 0);
    $histogram[14] = 5;
    $speedByHour = array_fill(0, 24, ['samples' => 0, 'sum_speed_kph' => 0.0]);
    $speedByHour[14] = ['samples' => 5, 'sum_speed_kph' => 20.0]; // avg hora = 4

    StreetStatsRecord::factory()->create([
        'segment_key' => sha1('111-222'),
        'sample_count' => 5,
        'avg_speed_kph' => 20.0,
        'min_speed_kph' => 3.0,
        'hour_histogram' => $histogram,
        'speed_by_hour' => $speedByHour,
    ]);

    $legs = trafficAwareEstimator()->legs(twoWaypoints());

    // 40*1.5 (clampeado) + 60*1.0 = 120.
    expect($legs[0]['duration_s'])->toBe(120.0);
});

it('degrada a la duración plana de OSRM cuando no hay histórico', function (): void {
    Http::fake(['*' => Http::response(fakeOsrmRouteBody(), 200)]);

    // Sin sembrar ningún segmento: ambos factores 1.0 → duración = 40 + 60 = 100 (OSRM plano).
    $legs = trafficAwareEstimator()->legs(twoWaypoints());

    expect($legs[0]['duration_s'])->toBe(100.0)
        ->and($legs[0]['distance_m'])->toBe(1000.0);
});

it('ignora el histórico de otra hora distinta de la actual', function (): void {
    Http::fake(['*' => Http::response(fakeOsrmRouteBody(), 200)]);

    // Lento, pero a la hora 9 (no la 14 del reloj): no ajusta.
    $speedByHour = array_fill(0, 24, ['samples' => 0, 'sum_speed_kph' => 0.0]);
    $speedByHour[9] = ['samples' => 5, 'sum_speed_kph' => 50.0];

    StreetStatsRecord::factory()->create([
        'segment_key' => sha1('111-222'),
        'sample_count' => 5,
        'avg_speed_kph' => 20.0,
        'min_speed_kph' => 8.0,
        'hour_histogram' => array_fill(0, 24, 0),
        'speed_by_hour' => $speedByHour,
    ]);

    $legs = trafficAwareEstimator()->legs(twoWaypoints());

    expect($legs[0]['duration_s'])->toBe(100.0);
});

it('es fail-open: devuelve null sin host OSRM configurado', function (): void {
    config()->set('logistics-telemetry.eta.osrm_host', '');

    expect(trafficAwareEstimator()->legs(twoWaypoints()))->toBeNull();
});

it('es fail-open: devuelve null cuando OSRM responde error HTTP', function (): void {
    Http::fake(['*' => Http::response(null, 500)]);

    expect(trafficAwareEstimator()->legs(twoWaypoints()))->toBeNull();
});
