<?php

declare(strict_types=1);

use App\Support\Kpi\KpiSnapshots;
use App\Support\Kpi\KpiValues;

// Cobertura del resolutor de valores REALES de los KPIs del catálogo y de su serie histórica. KpiValues lee
// los read-services de cada contexto por el QueryBus (tolerante: cada KPI cae a null si su fuente no está);
// KpiSnapshots guarda/lee la foto diaria escalada (×100) en cockpit_metric_snapshots. Requieren la base.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
});

it('resuelve el mapa de KPIs del catálogo con valores float o null', function (): void {
    $all = app(KpiValues::class)->all();

    expect($all)->toHaveKeys(['on_time_rate', 'delivery_effectiveness', 'cost_per_km', 'fleet_utilization', 'stock_turnover']);

    foreach ($all as $value) {
        expect($value === null || is_float($value))->toBeTrue();
    }
});

it('un KPI por código fuera del catálogo es null', function (): void {
    expect(app(KpiValues::class)->value('no_existe'))->toBeNull();
});

it('guarda, des-escala y compara la foto histórica de un KPI', function (): void {
    $snapshots = new KpiSnapshots;

    // Sin línea base previa, el valor anterior es null.
    expect($snapshots->priorValue('on_time_rate', '2026-01-01'))->toBeNull();

    // Escribe dos fotos: el valor real se guarda ×100 y vuelve a su escala al leerlo.
    expect($snapshots->write('on_time_rate', 91.5, '2026-01-01'))->toBeTrue()
        ->and($snapshots->write('on_time_rate', 88.0, '2026-01-02'))->toBeTrue();

    // El valor anterior a 2026-01-02 es la foto del 2026-01-01, des-escalada.
    expect($snapshots->priorValue('on_time_rate', '2026-01-02'))->toBe(91.5);
});
