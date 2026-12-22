<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\FleetOps\Application\Query\GetFuelAnomalies\GetFuelAnomalies;
use Logistics\FleetOps\Application\Query\GetFuelAnomalies\GetFuelAnomaliesHandler;
use Logistics\FleetOps\Infrastructure\Persistence\Eloquent\Factory\RefuelFactory;
use Logistics\FleetOps\Infrastructure\Persistence\Eloquent\Factory\VehicleProfileFactory;

/**
 * Cobertura del barrido detective de anomalías de combustible (C4) contra PostgreSQL (logistics_test): el
 * comando lee las cargas del read store, corre el escáner de dominio y —si hay anomalías— emite un único
 * evento de resumen al outbox y devuelve exit !=0. La query puntual por vehículo usa el mismo escáner.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('reporta "no anomalies" y exit 0 cuando no hay cargas', function (): void {
    $this->artisan('logistics:fleetops:scan-fuel-anomalies')
        ->expectsOutputToContain('no anomalies detected')
        ->assertExitCode(0);
});

it('detecta capacidad excedida, emite al outbox y devuelve exit !=0', function (): void {
    $vehicleId = '01929a00-0000-7000-8000-00000000f001';
    VehicleProfileFactory::new()->forVehicle($vehicleId)->create(['tank_liters' => 50]);
    // Carga de 90 L en un tanque de 50 L: imposible → anomalía crítica.
    RefuelFactory::new()->forVehicle($vehicleId)->create([
        'liters' => 90.0,
        'full_tank' => true,
        'odometer_km' => 1000,
        'refueled_at' => '2026-01-10 08:00:00+00:00',
    ]);

    $this->artisan('logistics:fleetops:scan-fuel-anomalies')
        ->expectsOutputToContain('anomaly(ies) detected')
        ->assertExitCode(1);

    expect(DB::table('outbox_messages')->where('event_name', 'fleetops.fuel_anomalies_detected')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('la query puntual por vehículo devuelve la anomalía de capacidad', function (): void {
    $vehicleId = '01929a00-0000-7000-8000-00000000f002';
    VehicleProfileFactory::new()->forVehicle($vehicleId)->create(['tank_liters' => 40]);
    RefuelFactory::new()->forVehicle($vehicleId)->create([
        'liters' => 80.0,
        'full_tank' => true,
        'odometer_km' => 2000,
        'refueled_at' => '2026-01-11 08:00:00+00:00',
    ]);

    $view = app(GetFuelAnomaliesHandler::class)->handle(new GetFuelAnomalies(vehicleId: $vehicleId));
    $data = $view->toArray();

    expect($data['count'])->toBeGreaterThanOrEqual(1)
        ->and($data['by_severity'])->toHaveKey('critical')
        ->and($data['anomalies'][0]['vehicle_id'])->toBe($vehicleId);
});
