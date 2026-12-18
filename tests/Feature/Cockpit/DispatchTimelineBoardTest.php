<?php

declare(strict_types=1);

use App\Support\Cockpit\DispatchTimeline;
use Illuminate\Support\Facades\DB;
use Logistics\Fleet\Database\Factories\DriverFactory;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Gantt del despacho del día: resuelve placa, chofer y paradas de TODOS los carriles con consultas whereIn
 * batch (sin el N+1 de una consulta por carril). Contra logistics_test (pgsql).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }
});

it('arma los carriles del día resolviendo placa, chofer y paradas en batch', function (): void {
    $day = '2026-12-18';
    $vehicle = VehicleFactory::new()->create(['plate' => 'DTL-777']);
    $driver = DriverFactory::new()->create(['name' => 'Pedro Timeline']);

    $routeId = Uuid::generate()->value;
    DB::table('execution_driver_routes')->insert([
        'id' => $routeId,
        'vehicle_id' => $vehicle->id,
        'driver_id' => $driver->id,
        'route_date' => $day,
        'status' => 'planned',
    ]);
    DB::table('execution_driver_route_stops')->insert([
        'id' => Uuid::generate()->value,
        'route_id' => $routeId,
        'shipment_id' => Uuid::generate()->value,
        'sequence' => 1,
        'order_reference' => 'ORD-TL-1',
        'customer_name' => 'Cliente TL',
        // Offset +00:00 explícito: el container corre en America/La_Paz.
        'eta' => '2026-12-18 14:00:00+00:00',
        'status' => 'PENDING',
    ]);

    $board = app(DispatchTimeline::class)->board($day);

    expect($board['date'])->toBe($day)
        ->and($board['lanes'])->toHaveCount(1);

    $lane = $board['lanes'][0];
    expect($lane['vehicle'])->toBe('DTL-777')              // placa, nunca el UUID
        ->and($lane['driver'])->toBe('Pedro Timeline')      // nombre, nunca el UUID
        ->and($lane['vehicle_id'])->toBe((string) $vehicle->id)
        ->and($lane['stop_count'])->toBe(1)
        ->and($lane['stops'][0]['ref'])->toBe('ORD-TL-1')   // referencia legible
        ->and($lane['stops'][0]['eta'])->toMatch('/^\d{2}:\d{2}$/');
});

it('es tolerante a un día sin rutas (estructura estable, sin carriles)', function (): void {
    $board = app(DispatchTimeline::class)->board('2000-01-01');

    expect($board)->toHaveKeys(['date', 'window', 'lanes'])
        ->and($board['date'])->toBe('2000-01-01')
        ->and($board['lanes'])->toBe([]);
});
