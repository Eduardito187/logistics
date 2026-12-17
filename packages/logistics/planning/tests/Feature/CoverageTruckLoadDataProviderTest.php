<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Planning\Application\ReadModel\TruckLoadData;
use Logistics\Planning\Infrastructure\Adapter\DbTruckLoadDataProvider;

/**
 * Cobertura del adaptador DbTruckLoadDataProvider (Patrón 5 del brief): lectura cross-context en lote de la
 * foto del cajón del vehículo y de los bultos del plan del día (paradas → líneas → catálogo). Se insertan
 * filas reales por `DB::table` con UUID válido (columnas uuid) y se verifica el armado de TruckLoadData.
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('devuelve null para un id de vehículo vacío o inexistente', function (): void {
    $provider = new DbTruckLoadDataProvider;

    expect($provider->forVehicleAndDate('  ', '2026-11-10'))->toBeNull()
        ->and($provider->forVehicleAndDate((string) Str::uuid7(), '2026-11-10'))->toBeNull();
});

it('devuelve la foto del cajón sin bultos cuando el vehículo no tiene plan ese día', function (): void {
    $vehicle = VehicleFactory::new()->create();
    $provider = new DbTruckLoadDataProvider;

    $data = $provider->forVehicleAndDate((string) $vehicle->id, '2026-11-10');

    expect($data)->toBeInstanceOf(TruckLoadData::class)
        ->and($data->plate)->toBe($vehicle->plate)
        ->and($data->planExists)->toBeFalse()
        ->and($data->items)->toBe([]);
});

it('arma los bultos del plan agrupados por parada y SKU, con medidas del catálogo', function (): void {
    $vehicle = VehicleFactory::new()->create();
    $planId = (string) Str::uuid7();
    $shipmentId = (string) Str::uuid7();

    DB::table('planning_plans')->insert([
        'id' => $planId,
        'plan_date' => '2026-11-10',
        'vehicle_id' => (string) $vehicle->id,
        'status' => 'published',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('planning_plan_stops')->insert([
        'id' => (string) Str::uuid7(),
        'plan_id' => $planId,
        'shipment_id' => $shipmentId,
        'sequence' => 1,
        'order_reference' => 'ORD-TL-1',
        'customer_name' => 'Cliente Prueba',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('shipment_lines')->insert([
        'id' => (string) Str::uuid7(),
        'shipment_id' => $shipmentId,
        'sku' => 'DIS-TL-1',
        'product_name' => 'Heladera',
        'quantity' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('commerce_products')->insert([
        'id' => (string) Str::uuid7(),
        'name' => 'Heladera 300L',
        'canonical_sku' => 'DIS-TL-1',
        'status' => 'published',
        'variants' => '[]',
        'media' => '[]',
        'length_cm' => 70.0,
        'width_cm' => 65.0,
        'height_cm' => 160.0,
        'weight_kg' => 55.0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $data = (new DbTruckLoadDataProvider)->forVehicleAndDate((string) $vehicle->id, '2026-11-10');

    expect($data)->toBeInstanceOf(TruckLoadData::class)
        ->and($data->planExists)->toBeTrue()
        ->and($data->items)->toHaveCount(1);

    $item = $data->items[0];
    expect($item->sku)->toBe('DIS-TL-1')
        ->and($item->quantity)->toBe(2)
        ->and($item->label)->toBe('Heladera 300L')
        ->and($item->stopSequence)->toBe(1)
        ->and($item->destinationLabel)->toBe('Cliente Prueba');
});
