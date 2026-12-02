<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Notifications\Domain\Contract\NotificationVariableProvider;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Variables del aviso de coordinación de llegada (OLA 2 — 2.2): {{city}}, {{carrier_name}} y
 * {{carrier_contact}}. El carrier del envío se resuelve por el tramo tercerizado (third_party) de su
 * itinerario o por el viaje del transportista; si no se resuelve, las claves quedan ausentes (tolerante).
 * Corre contra PostgreSQL (logistics_test).
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere el stack de Laravel booteado dentro de los containers.',
);

/**
 * Inserta un envío mínimo con ciudad de destino y devuelve su id.
 */
function coordShipment(string $city): string
{
    $shipmentId = Uuid::generate()->value;

    DB::table('shipments')->insert([
        'id' => $shipmentId,
        'source' => 'ecommerce',
        'external_id' => 'ORD-COORD-'.substr($shipmentId, 0, 8),
        'customer_name' => 'Ada Lovelace',
        'address_text' => 'Av. Siempre Viva 123',
        'address_confidence' => 80,
        'address_confidence_level' => 'high',
        'status' => 'received',
        'city' => $city,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $shipmentId;
}

/**
 * Inserta un transportista con nombre de contacto y teléfono, y devuelve su id.
 */
function coordCarrier(?string $contactName, ?string $contactPhone): string
{
    $carrierId = Uuid::generate()->value;

    DB::table('carriers')->insert([
        'id' => $carrierId,
        'name' => 'Transportes del Sur',
        'tax_id' => 'TAX-'.substr($carrierId, 0, 12),
        'status' => 'active',
        'documents' => '[]',
        'contact_name' => $contactName,
        'contact_phone' => $contactPhone,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $carrierId;
}

it('resolves carrier variables from the third_party leg of the itinerary', function (): void {
    $shipmentId = coordShipment('Tarija');
    $carrierId = coordCarrier('Juan Pérez', '+59171234567');

    DB::table('shipment_legs')->insert([
        'id' => Uuid::generate()->value,
        'shipment_id' => $shipmentId,
        'seq' => 1,
        'haulage_mode' => 'third_party',
        'carrier_id' => $carrierId,
        'status' => 'in_transit',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $vars = app(NotificationVariableProvider::class)
        ->variablesFor($shipmentId, MessageType::ArrivedAtCityCoordination);

    expect($vars['city'])->toBe('Tarija')
        ->and($vars['carrier_name'])->toBe('Juan Pérez')
        ->and($vars['carrier_contact'])->toBe('+59171234567');
});

it('resolves carrier variables from the carrier trip when there is no third_party leg', function (): void {
    $shipmentId = coordShipment('Sucre');
    $carrierId = coordCarrier('Rosa Núñez', '+59176543210');
    $tripId = Uuid::generate()->value;

    DB::table('carrier_trips')->insert([
        'id' => $tripId,
        'carrier_id' => $carrierId,
        'corridor_from' => 'SCZ',
        'corridor_to' => 'SRE',
        'status' => 'in_transit',
        'scheduled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('carrier_trip_shipments')->insert([
        'trip_id' => $tripId,
        'shipment_id' => $shipmentId,
        'position' => 0,
        'created_at' => now(),
    ]);

    $vars = app(NotificationVariableProvider::class)
        ->variablesFor($shipmentId, MessageType::ArrivedAtCityCoordination);

    expect($vars['carrier_name'])->toBe('Rosa Núñez')
        ->and($vars['carrier_contact'])->toBe('+59176543210');
});

it('falls back to the carrier name when there is no contact name', function (): void {
    $shipmentId = coordShipment('Potosí');
    $carrierId = coordCarrier(null, '+59170000000');

    DB::table('shipment_legs')->insert([
        'id' => Uuid::generate()->value,
        'shipment_id' => $shipmentId,
        'seq' => 1,
        'haulage_mode' => 'third_party',
        'carrier_id' => $carrierId,
        'status' => 'in_transit',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $vars = app(NotificationVariableProvider::class)
        ->variablesFor($shipmentId, MessageType::ArrivedAtCityCoordination);

    // Sin contacto nominal, {{carrier_name}} cae a la razón social del transportista.
    expect($vars['carrier_name'])->toBe('Transportes del Sur')
        ->and($vars['carrier_contact'])->toBe('+59170000000');
});

it('omits carrier variables when the shipment has no carrier assigned', function (): void {
    $shipmentId = coordShipment('Cochabamba');

    $vars = app(NotificationVariableProvider::class)
        ->variablesFor($shipmentId, MessageType::ArrivedAtCityCoordination);

    expect($vars)->not->toHaveKey('carrier_name')
        ->and($vars)->not->toHaveKey('carrier_contact')
        // La ciudad sí se resuelve (viene del propio envío).
        ->and($vars['city'])->toBe('Cochabamba');
});
