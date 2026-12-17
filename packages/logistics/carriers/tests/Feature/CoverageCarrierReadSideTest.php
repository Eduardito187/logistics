<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Carriers\Application\ReadModel\CarrierShipmentLocation;
use Logistics\Carriers\Infrastructure\ReadSide\DbCarrierServiceShifts;
use Logistics\Carriers\Infrastructure\ReadSide\DbCarrierShipmentLocator;

/**
 * Cobertura de los adaptadores SQL del lado de lectura/escritura del contexto carriers (CQRS): los turnos
 * de servicio por municipio (`carrier_service_shifts`) y el localizador de un envío en su viaje de
 * transportista. Solo acceso de datos: se insertan filas reales y se asertan las formas devueltas.
 *
 * Corre contra logistics_test (RefreshDatabase); se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
});

it('configura turnos de servicio de forma idempotente y los devuelve ordenados', function (): void {
    $shifts = new DbCarrierServiceShifts;
    $carrierId = Str::uuid7()->toString();

    $shifts->set($carrierId, 'La Paz', 'turno-tarde');
    $shifts->set($carrierId, 'La Paz', 'turno-maniana');
    // Repetir el mismo trío no duplica (insertOrIgnore + PK compuesta).
    $shifts->set($carrierId, 'La Paz', 'turno-tarde');

    expect($shifts->shiftIdsFor($carrierId, 'La Paz'))->toBe(['turno-maniana', 'turno-tarde']);
    expect(DB::table('carrier_service_shifts')->where('carrier_id', $carrierId)->count())->toBe(2);
});

it('ignora el alta de turno con campos vacíos', function (): void {
    $shifts = new DbCarrierServiceShifts;
    $carrierId = Str::uuid7()->toString();

    $shifts->set($carrierId, '   ', 'turno-tarde');
    $shifts->set($carrierId, 'La Paz', '  ');

    expect($shifts->shiftIdsFor($carrierId, 'La Paz'))->toBe([]);
});

it('devuelve lista vacía de turnos para un transportista sin id', function (): void {
    $shifts = new DbCarrierServiceShifts;

    expect($shifts->shiftIdsFor('', 'La Paz'))->toBe([])
        ->and($shifts->allFor(''))->toBe([]);
});

it('lista todos los turnos de un transportista como pares municipio → turno', function (): void {
    $shifts = new DbCarrierServiceShifts;
    $carrierId = Str::uuid7()->toString();

    $shifts->set($carrierId, 'Santa Cruz', 'turno-noche');
    $shifts->set($carrierId, 'La Paz', 'turno-maniana');

    expect($shifts->allFor($carrierId))->toBe([
        ['municipality' => 'La Paz', 'shift_id' => 'turno-maniana'],
        ['municipality' => 'Santa Cruz', 'shift_id' => 'turno-noche'],
    ]);
});

it('ubica un envío en el viaje de transportista más reciente', function (): void {
    $locator = new DbCarrierShipmentLocator;
    $carrierId = Str::uuid7()->toString();
    $shipmentId = Str::uuid7()->toString();

    $viejoTrip = Str::uuid7()->toString();
    $nuevoTrip = Str::uuid7()->toString();

    DB::table('carrier_trips')->insert([
        [
            'id' => $viejoTrip,
            'carrier_id' => Str::uuid7()->toString(),
            'corridor_from' => 'CD-LPZ',
            'corridor_to' => 'CD-SCZ',
            'status' => 'closed',
            'scheduled_at' => now()->subDays(5),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => $nuevoTrip,
            'carrier_id' => $carrierId,
            'corridor_from' => 'CD-LPZ',
            'corridor_to' => 'CD-CBB',
            'status' => 'scheduled',
            'scheduled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    DB::table('carrier_trip_shipments')->insert([
        ['trip_id' => $viejoTrip, 'shipment_id' => $shipmentId, 'position' => 0, 'created_at' => now()],
        ['trip_id' => $nuevoTrip, 'shipment_id' => $shipmentId, 'position' => 0, 'created_at' => now()],
    ]);

    $location = $locator->locate($shipmentId);

    expect($location)->toBeInstanceOf(CarrierShipmentLocation::class)
        ->and($location->carrierId)->toBe($carrierId)
        ->and($location->corridorFrom)->toBe('CD-LPZ')
        ->and($location->corridorTo)->toBe('CD-CBB');
});

it('devuelve null al ubicar un envío sin viaje o con id vacío', function (): void {
    $locator = new DbCarrierShipmentLocator;

    expect($locator->locate(''))->toBeNull()
        ->and($locator->locate(Str::uuid7()->toString()))->toBeNull();
});
