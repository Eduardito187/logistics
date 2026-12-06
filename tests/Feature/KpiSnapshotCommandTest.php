<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Foto histórica diaria de los KPIs del catálogo (OLA V / F9): el comando `kpi:snapshot` escribe una fila por
// KPI con valor en `cockpit_metric_snapshots` (claves `kpi.<code>`), escalada ×100, e idempotente por
// KPI+fecha. Requiere PostgreSQL (base logistics_test).

beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    Cache::flush();
    DB::table('cockpit_metric_snapshots')->delete();
    DB::table('execution_deliveries')->delete();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

function seedDelivery(string $status): void
{
    DB::table('execution_deliveries')->insert([
        'id' => (string) Str::uuid(),
        'shipment_id' => (string) Str::uuid(),
        'vehicle_id' => (string) Str::uuid(),
        'status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('escribe la foto de un KPI con valor en cockpit_metric_snapshots (escalado ×100)', function (): void {
    // 3 entregadas + 1 fallida → efectividad = 75% → guardada como 7500 (×100).
    seedDelivery('DELIVERED');
    seedDelivery('DELIVERED');
    seedDelivery('DELIVERED');
    seedDelivery('FAILED');

    Artisan::call('kpi:snapshot');

    $today = now()->toDateString();
    $row = DB::table('cockpit_metric_snapshots')
        ->where('metric_key', 'kpi.delivery_effectiveness')
        ->where('captured_on', $today)
        ->first();

    expect($row)->not->toBeNull()
        ->and((int) $row->value)->toBe(7500);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('es idempotente en el día (no duplica la fila por KPI)', function (): void {
    seedDelivery('DELIVERED');
    seedDelivery('FAILED');

    Artisan::call('kpi:snapshot');
    $firstCount = DB::table('cockpit_metric_snapshots')->where('metric_key', 'kpi.delivery_effectiveness')->count();

    Cache::flush();
    Artisan::call('kpi:snapshot');
    $secondCount = DB::table('cockpit_metric_snapshots')->where('metric_key', 'kpi.delivery_effectiveness')->count();

    expect($firstCount)->toBe(1)->and($secondCount)->toBe(1);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('no escribe foto para un KPI sin dato (null) y no revienta', function (): void {
    // Sin entregas, sin flota, sin inventario → todos los KPIs null → nada que guardar.
    $exit = Artisan::call('kpi:snapshot');

    expect($exit)->toBe(0)
        ->and(DB::table('cockpit_metric_snapshots')->where('metric_key', 'like', 'kpi.%')->count())->toBe(0);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');
