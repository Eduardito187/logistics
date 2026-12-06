<?php

declare(strict_types=1);

use App\Support\Cockpit\ReportBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Reportes PARAMETRIZABLES (OLA V / F9): ReportBuilder respeta los filtros (rango de fechas, estado, nivel de
// servicio, nodo) al componer los datasets exportables. Requiere PostgreSQL (base logistics_test).

beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    DB::table('shipments')->delete();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

function seedShipment(array $overrides = []): string
{
    $id = (string) Str::uuid();
    DB::table('shipments')->insert(array_merge([
        'id' => $id,
        'source' => 'test',
        'external_id' => 'EXT-'.substr($id, 0, 8),
        'order_reference' => 'ORD-'.substr($id, 0, 6),
        'customer_name' => 'Cliente Prueba',
        'address_text' => 'Calle Falsa 123',
        'address_confidence' => 90,
        'address_confidence_level' => 'high',
        'status' => 'RECEIVED',
        'service_level' => 'standard',
        'destination_node_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    return $id;
}

/** Suma de conteos de un dataset de serie diaria [fecha, conteo]. */
function seriesTotal(array $rows): int
{
    return array_sum(array_map(static fn (array $r): int => (int) $r[1], $rows));
}

it('respeta el rango de fechas en los recibidos por día', function (): void {
    $today = now()->toDateString();
    seedShipment(['created_at' => now()]);
    seedShipment(['created_at' => now()]);
    seedShipment(['created_at' => now()->subDays(30)]); // fuera del rango

    $builder = app(ReportBuilder::class);
    $csv = $builder->csv('received', ['from' => $today, 'to' => $today]);

    expect(seriesTotal($csv['rows']))->toBe(2);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('respeta el filtro de estado en la distribución por estado', function (): void {
    $today = now()->toDateString();
    seedShipment(['status' => 'RECEIVED']);
    seedShipment(['status' => 'RECEIVED']);
    seedShipment(['status' => 'DELIVERED']);

    $builder = app(ReportBuilder::class);

    $all = $builder->csv('status', ['from' => $today, 'to' => $today]);
    $received = $builder->csv('status', ['from' => $today, 'to' => $today, 'status' => 'RECEIVED']);

    // Sin filtro: dos estados presentes. Con filtro: solo "Recibidos" con 2.
    expect(count($all['rows']))->toBe(2)
        ->and($received['rows'])->toBe([['Recibidos', 2]]);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('respeta el filtro de nivel de servicio', function (): void {
    $today = now()->toDateString();
    seedShipment(['service_level' => 'standard']);
    seedShipment(['service_level' => 'express']);
    seedShipment(['service_level' => 'express']);

    $builder = app(ReportBuilder::class);
    $csv = $builder->csv('received', ['from' => $today, 'to' => $today, 'service_level' => 'express']);

    expect(seriesTotal($csv['rows']))->toBe(2);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('el detalle de envíos usa la referencia legible y nunca el UUID', function (): void {
    $today = now()->toDateString();
    $id = seedShipment(['order_reference' => 'ORD-LEGIBLE']);

    $builder = app(ReportBuilder::class);
    $csv = $builder->csv('shipments', ['from' => $today, 'to' => $today]);

    expect($csv['rows'])->toHaveCount(1)
        ->and($csv['rows'][0][0])->toBe('ORD-LEGIBLE');

    // El UUID del envío no aparece en ninguna celda del detalle.
    foreach ($csv['rows'] as $row) {
        foreach ($row as $cell) {
            expect((string) $cell)->not->toBe($id);
        }
    }
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');
