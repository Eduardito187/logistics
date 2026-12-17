<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Domain\ValueObject\DeliveryMode;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;
use Logistics\Shipments\Infrastructure\ReadModel\DbDeliveryModeReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbOrderLookupReader;

/**
 * Cobertura de lectores SQL de la capa Infrastructure de shipments (Db*) que estaban a 0%. Siembran filas
 * contra la base real (logistics_test) y asertan la forma primitiva/VO que devuelven, incluyendo los caminos
 * tolerantes (nodo desconocido, sin seguimiento). Lecturas puntuales por el query builder.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (logistics_test).');
    }
});

/**
 * Inserta un nodo de red con el tipo dado y devuelve su id (UUID v7). Columns mínimas NOT NULL de la tabla.
 */
function covInsertNetworkNode(string $type): string
{
    $id = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => 'COV-'.substr($id, -8),
        'name' => 'Nodo '.strtoupper($type),
        'type' => $type,
        'lat' => -16.5,
        'lng' => -68.1,
        'status' => 'active',
    ]);

    return $id;
}

// --- DbDeliveryModeReader ---

it('DeliveryModeReader deriva recojo en tienda para nodos tienda y domicilio para el resto', function (): void {
    $reader = new DbDeliveryModeReader(app('db')->connection());
    $storeId = covInsertNetworkNode('store');
    $cdId = covInsertNetworkNode('cd');
    $unknownId = Uuid::generate()->value; // No existe en la tabla.

    $modes = $reader->forDestinationNodes([$storeId, $cdId, $unknownId]);

    expect($modes[$storeId])->toBe(DeliveryMode::StorePickup)
        ->and($modes[$cdId])->toBe(DeliveryMode::HomeDelivery)
        // Nodo desconocido → el caso seguro es domicilio.
        ->and($modes[$unknownId])->toBe(DeliveryMode::HomeDelivery);
});

it('DeliveryModeReader devuelve vacío sin nodos', function (): void {
    expect((new DbDeliveryModeReader(app('db')->connection()))->forDestinationNodes([]))->toBe([]);
});

// --- DbOrderLookupReader ---

it('OrderLookupReader encuentra el envío por código externo y por referencia de orden', function (): void {
    $reader = new DbOrderLookupReader(app('db')->connection());
    $record = ShipmentRecord::factory()->create([
        'external_id' => '778899',
        'order_reference' => 'ORD-778899',
    ]);

    expect($reader->shipmentIdsByCode('778899', 10))->toContain($record->id)
        ->and($reader->shipmentIdsByCode('ORD-778899', 10))->toContain($record->id)
        // Código inexistente → lista vacía.
        ->and($reader->shipmentIdsByCode('000000', 10))->toBe([]);
});

it('OrderLookupReader arma los hechos de ruta con seguridad cuando no hay seguimiento vivo', function (): void {
    $reader = new DbOrderLookupReader(app('db')->connection());
    $record = ShipmentRecord::factory()->create([
        'external_id' => '112233',
        'order_reference' => 'ORD-112233',
    ]);

    $facts = $reader->routeFacts([$record->id]);

    expect($facts)->toHaveKey($record->id)
        ->and($facts[$record->id]->orderReference)->toBe('ORD-112233')
        ->and($facts[$record->id]->trackingOnRoute)->toBeFalse()
        ->and($facts[$record->id]->liveOnRoute)->toBeFalse();

    // Un id sin forma de UUID se ignora (nunca se compara contra una columna uuid).
    expect($reader->routeFacts(['no-uuid']))->toBe([]);
});

it('OrderLookupReader resuelve nombres de nodo por id', function (): void {
    $reader = new DbOrderLookupReader(app('db')->connection());
    $nodeId = covInsertNetworkNode('store');

    $names = $reader->nodeNames([$nodeId]);

    expect($names)->toHaveKey($nodeId)
        ->and($names[$nodeId])->toBe('Nodo STORE');
});
