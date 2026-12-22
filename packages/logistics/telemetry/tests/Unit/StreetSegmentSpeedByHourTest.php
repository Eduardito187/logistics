<?php

declare(strict_types=1);

use Logistics\Telemetry\Domain\Model\StreetSegmentStats;
use Logistics\Telemetry\Domain\ValueObject\StreetSegmentId;

/**
 * Dominio puro (sin DB): acumulación de la velocidad-por-hora en StreetSegmentStats y cálculo del factor de
 * tráfico `avgGlobal / avgHora`. Determinista; fechas con offset explícito cuando hacen falta.
 */
function newSegment(): StreetSegmentStats
{
    return StreetSegmentStats::start(
        StreetSegmentId::generate(),
        sha1('111-222'),
        'Av. Test',
        [['lat' => -16.5, 'lng' => -68.15], ['lat' => -16.51, 'lng' => -68.16]],
    );
}

it('arranca con 24 franjas de velocidad-por-hora vacías', function (): void {
    $speedByHour = newSegment()->speedByHour();

    expect($speedByHour)->toHaveCount(24)
        ->and($speedByHour[0])->toBe(['samples' => 0, 'sum_speed_kph' => 0.0])
        ->and($speedByHour[23])->toBe(['samples' => 0, 'sum_speed_kph' => 0.0]);
});

it('addSample acumula la velocidad en la franja horaria correcta', function (): void {
    $segment = newSegment();
    $segment->addSample(10.0, 30, 8);
    $segment->addSample(20.0, 30, 8);
    $segment->addSample(40.0, 30, 10);

    $byHour = $segment->speedByHour();

    expect($byHour[8])->toBe(['samples' => 2, 'sum_speed_kph' => 30.0])
        ->and($byHour[10])->toBe(['samples' => 1, 'sum_speed_kph' => 40.0])
        ->and($byHour[9])->toBe(['samples' => 0, 'sum_speed_kph' => 0.0])
        // El resto del agregado sigue funcionando: 3 muestras, histograma coherente.
        ->and($segment->sampleCount())->toBe(3)
        ->and($segment->hourHistogram()[8])->toBe(2);
});

it('calcula el factor de tráfico como velocidad promedio global sobre la de la hora', function (): void {
    $segment = newSegment();
    // Hora 8: 3 muestras lentas (10 km/h). Hora 10: 1 muestra rápida (30 km/h).
    $segment->addSample(10.0, 30, 8);
    $segment->addSample(10.0, 30, 8);
    $segment->addSample(10.0, 30, 8);
    $segment->addSample(30.0, 30, 10);

    // Promedio global = (10+10+10+30)/4 = 15. A la hora 8 = 10 → factor 15/10 = 1.5 (más lento = > 1).
    expect($segment->speedFactorForHour(8, 3))->toBe(1.5)
        // La hora 10 tiene 1 muestra (< 3): sin dato suficiente, factor null.
        ->and($segment->speedFactorForHour(10, 3))->toBeNull()
        // Hora sin muestras: null.
        ->and($segment->speedFactorForHour(12, 3))->toBeNull()
        // Hora fuera de rango: null.
        ->and($segment->speedFactorForHour(24, 3))->toBeNull();
});

it('addHourlySpeedSample repuebla solo la velocidad por hora sin tocar las demás columnas', function (): void {
    // Agregado ya consolidado (como tras el agregado diario): promedio global 15, 10 muestras.
    $segment = StreetSegmentStats::reconstitute(
        StreetSegmentId::generate(),
        sha1('222-333'),
        'Av. Consolidada',
        [['lat' => -16.5, 'lng' => -68.15]],
        10,
        15.0,
        5.0,
        100,
        null,
        array_fill(0, 24, 0),
        [],
    );

    $segment->addHourlySpeedSample(10.0, 8);
    $segment->addHourlySpeedSample(10.0, 8);
    $segment->addHourlySpeedSample(10.0, 8);

    expect($segment->speedByHour()[8])->toBe(['samples' => 3, 'sum_speed_kph' => 30.0])
        // Las columnas consolidadas NO cambian (no recuenta muestras ni promedio).
        ->and($segment->sampleCount())->toBe(10)
        ->and($segment->averageSpeedKph())->toBe(15.0)
        ->and($segment->totalSeconds())->toBe(100)
        // Y el factor usa el promedio consolidado (15) contra la hora (10) → 1.5.
        ->and($segment->speedFactorForHour(8, 3))->toBe(1.5);
});

it('reconstituye con velocidad-por-hora vacía o incompleta a 24 franjas (compatibilidad hacia atrás)', function (): void {
    $segment = StreetSegmentStats::reconstitute(
        StreetSegmentId::generate(),
        sha1('333-444'),
        null,
        [],
        5,
        20.0,
        10.0,
        50,
        null,
        array_fill(0, 24, 0),
        [], // fila previa a la migración: sin speed_by_hour
    );

    expect($segment->speedByHour())->toHaveCount(24)
        ->and($segment->speedByHour()[14])->toBe(['samples' => 0, 'sum_speed_kph' => 0.0]);
});
