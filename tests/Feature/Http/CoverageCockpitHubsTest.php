<?php

declare(strict_types=1);

use App\Support\Cockpit\AnalyticsBoard;
use App\Support\Cockpit\CarrierHub;
use App\Support\Cockpit\CockpitTrends;
use App\Support\Cockpit\DriverHub;
use App\Support\Cockpit\EntityTimeline;
use App\Support\Cockpit\FlaggedRoute;
use App\Support\Cockpit\HelperHub;
use App\Support\Cockpit\NodeHub;
use App\Support\Cockpit\OperationsBrief;
use App\Support\Cockpit\ReturnHub;
use App\Support\Cockpit\ShipmentHub;
use App\Support\Cockpit\VehicleHub;
use Illuminate\Support\Str;

// Cobertura de los COMPOSITORES de lectura del cockpit (hubs 360 y tableros derivados) que alimentan las
// vistas Blade de Filament. Son servicios tolerantes: ante un id inexistente o una fuente ausente degradan a
// primitivos vacíos sin romper. Se ejercita cada rama "sin datos" (el grueso de los try/catch y defaults)
// resolviendo cada servicio del contenedor y pidiendo su vista con un UUID v7 válido que no existe.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
});

it('arma el resumen 360 de cada entidad sin datos y devuelve un array', function (string $hub): void {
    $overview = app($hub)->overview(Str::uuid7()->toString());

    expect($overview)->toBeArray();
})->with([
    'DriverHub' => DriverHub::class,
    'VehicleHub' => VehicleHub::class,
    'CarrierHub' => CarrierHub::class,
    'ReturnHub' => ReturnHub::class,
    'NodeHub' => NodeHub::class,
    'HelperHub' => HelperHub::class,
    'ShipmentHub' => ShipmentHub::class,
]);

it('la línea de tiempo de una entidad sin eventos es vacía', function (): void {
    expect(app(EntityTimeline::class)->forIds([Str::uuid7()->toString()]))->toBe([])
        ->and(app(EntityTimeline::class)->forIds([]))->toBe([]);
});

it('la ruta marcada corre sin incidentes y devuelve un array o null', function (): void {
    $current = app(FlaggedRoute::class)->current();

    expect($current === null || is_array($current))->toBeTrue();
});

it('el brief de operaciones compone resumen y propuestas sin datos', function (): void {
    $brief = app(OperationsBrief::class);

    expect($brief->summary())->toBeArray()
        ->and($brief->proposals())->toBeArray();
});

it('el tablero de analítica compone efectividad y top destinos', function (): void {
    $board = app(AnalyticsBoard::class);

    expect($board->effectiveness())->toBeArray()
        ->and($board->topDestinations())->toBeArray();
});

it('las tendencias del cockpit componen series y totales', function (): void {
    $trends = app(CockpitTrends::class);

    expect($trends->receivedPerDay())->toBeArray()
        ->and($trends->deliveredPerDay())->toBeArray()
        ->and($trends->statusDistribution())->toBeArray()
        ->and($trends->totals())->toBeArray();
});
