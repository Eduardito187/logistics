<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Fleet\Application\Query\GetVehicleSnapshot\GetVehicleSnapshot;
use Logistics\Fleet\Application\ReadModel\VehicleSnapshotView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Lado de lectura de la foto del vehículo (id, placa, estado) que consume la puerta de ejecución por el
 * QueryBus al asignar un camión, sin leer `fleet_vehicles` directo. Devuelve el vehículo exista cual sea su
 * estado: el filtro de «operativo» lo aplica quien consulta.
 */
beforeEach(function (): void {
    // El guardia de abajo salta la suite si no hay PostgreSQL real.
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function snapshotVehicle(string $status = 'available'): string
{
    $id = Uuid::generate()->value;
    DB::table('fleet_vehicles')->insert([
        'id' => $id,
        'plate' => strtoupper(substr(str_replace('-', '', $id), -6)),
        'capacity_kg' => 3000,
        'capacity_m3' => 12,
        'home_base_node_id' => Uuid::generate()->value,
        'status' => $status,
        'documents' => '[]',
    ]);

    return $id;
}

it('devuelve la foto del vehículo (id, placa, estado)', function (): void {
    $vehicleId = snapshotVehicle('in_service');

    /** @var VehicleSnapshotView|null $snapshot */
    $snapshot = app(QueryBus::class)->ask(new GetVehicleSnapshot($vehicleId));

    expect($snapshot)->toBeInstanceOf(VehicleSnapshotView::class)
        ->and($snapshot->id)->toBe($vehicleId)
        ->and($snapshot->status)->toBe('in_service')
        ->and($snapshot->plate)->toBe(strtoupper(substr(str_replace('-', '', $vehicleId), -6)));
});

it('devuelve el vehículo aunque no esté operativo (el filtro lo pone quien consulta)', function (): void {
    $vehicleId = snapshotVehicle('maintenance');

    /** @var VehicleSnapshotView|null $snapshot */
    $snapshot = app(QueryBus::class)->ask(new GetVehicleSnapshot($vehicleId));

    expect($snapshot)->not->toBeNull()
        ->and($snapshot->status)->toBe('maintenance');
});

it('devuelve null si el vehículo no existe', function (): void {
    expect(app(QueryBus::class)->ask(new GetVehicleSnapshot(Uuid::generate()->value)))->toBeNull();
});
