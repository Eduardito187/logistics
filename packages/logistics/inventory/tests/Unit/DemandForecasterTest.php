<?php

declare(strict_types=1);

use Logistics\Inventory\Domain\Service\DemandForecaster;
use Logistics\Inventory\Domain\ValueObject\DemandForecast;

/**
 * PRONÓSTICO DE DEMANDA (C2): servicio de dominio PURO (sin Laravel). Suavizado exponencial sobre la serie
 * diaria densificada; fallback a la media simple cuando hay pocos días con salida. Determinista.
 *
 * Las fechas llevan offset explícito +00:00 (container en America/La_Paz, CI en UTC): el densificado trabaja
 * por día calendario, así que fijamos el huso para que el conteo de días no dependa del entorno.
 */

/**
 * Ventana de prueba: construye from/to inclusivos en UTC a partir de dos fechas Y-m-d.
 *
 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
 */
function forecastWindow(string $fromDate, string $toDate): array
{
    return [
        new DateTimeImmutable($fromDate.'T00:00:00+00:00'),
        new DateTimeImmutable($toDate.'T00:00:00+00:00'),
    ];
}

it('promedia una serie estable al mismo nivel (alta confianza, suavizado)', function (): void {
    // 10 días consecutivos con salida 5: el SES converge exactamente a 5 y hay días de sobra (>= 7).
    $series = [];
    foreach (range(1, 10) as $d) {
        $series[] = ['day' => sprintf('2026-01-%02d 00:00:00', $d), 'qty' => 5];
    }
    [$from, $to] = forecastWindow('2026-01-01', '2026-01-10');

    $forecast = (new DemandForecaster)->forecast($series, $from, $to);

    expect($forecast)->toBeInstanceOf(DemandForecast::class)
        ->and($forecast->avgDailyDemand)->toBe(5.0)
        ->and($forecast->smoothedLevel)->toBe(5.0)
        ->and($forecast->observedDays)->toBe(10)
        ->and($forecast->totalObserved)->toBe(50);
});

it('reacciona a una serie creciente usando el nivel suavizado (alta confianza)', function (): void {
    // 10 días crecientes 1..10: con >= 7 días observados usa el suavizado; el nivel queda entre el mínimo y
    // el máximo de la serie y por encima del primer día (pondera lo reciente).
    $series = [];
    foreach (range(1, 10) as $d) {
        $series[] = ['day' => sprintf('2026-02-%02d 00:00:00', $d), 'qty' => $d];
    }
    [$from, $to] = forecastWindow('2026-02-01', '2026-02-10');

    $forecast = (new DemandForecaster)->forecast($series, $from, $to);

    expect($forecast->observedDays)->toBe(10)
        ->and($forecast->totalObserved)->toBe(55)
        ->and($forecast->avgDailyDemand)->toBe($forecast->smoothedLevel)
        ->and($forecast->smoothedLevel)->toBeGreaterThan(1.0)
        ->and($forecast->smoothedLevel)->toBeLessThan(10.0);
});

it('cae a la media simple del rango con una serie dispersa (baja confianza)', function (): void {
    // Solo 3 días con salida en una ventana de 30: por debajo del mínimo (7) → media simple del rango.
    $series = [
        ['day' => '2026-03-01 00:00:00', 'qty' => 10],
        ['day' => '2026-03-15 00:00:00', 'qty' => 10],
        ['day' => '2026-03-30 00:00:00', 'qty' => 10],
    ];
    [$from, $to] = forecastWindow('2026-03-01', '2026-03-30');

    $forecast = (new DemandForecaster)->forecast($series, $from, $to);

    // 30 días en el rango, total 30 → media 1.0. El suavizado NO se usa (baja confianza).
    expect($forecast->observedDays)->toBe(3)
        ->and($forecast->totalObserved)->toBe(30)
        ->and($forecast->avgDailyDemand)->toBe(1.0);
});

it('devuelve cero para una serie vacía', function (): void {
    [$from, $to] = forecastWindow('2026-04-01', '2026-04-30');

    $forecast = (new DemandForecaster)->forecast([], $from, $to);

    expect($forecast->avgDailyDemand)->toBe(0.0)
        ->and($forecast->smoothedLevel)->toBe(0.0)
        ->and($forecast->observedDays)->toBe(0)
        ->and($forecast->totalObserved)->toBe(0);
});

it('densifica los huecos como demanda 0 (un solo día con salida en la ventana)', function (): void {
    // Un único día con salida 70 en una ventana de 10: la media simple reparte sobre los 10 días (= 7.0),
    // no sobre el único día observado. Baja confianza (1 < 7 días).
    $series = [['day' => '2026-05-05 00:00:00', 'qty' => 70]];
    [$from, $to] = forecastWindow('2026-05-01', '2026-05-10');

    $forecast = (new DemandForecaster)->forecast($series, $from, $to);

    expect($forecast->observedDays)->toBe(1)
        ->and($forecast->totalObserved)->toBe(70)
        ->and($forecast->avgDailyDemand)->toBe(7.0);
});
