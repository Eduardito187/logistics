<?php

declare(strict_types=1);

use App\Support\Realtime\RealtimeScopeReader;
use Illuminate\Support\Str;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

// Cobertura del lector de ALCANCE de las señales de tiempo real: resuelve ciudad / nodo / referencia de un
// envío, vehículo, plan o pedido solo por el query builder. Se cubre la validación de UUID (un id sin forma
// de UUID corta a null sin tocar la base, evitando el 22P02 de PostgreSQL), los caminos vacíos y los que sí
// encuentran datos sembrados.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
    $this->reader = new RealtimeScopeReader;
});

it('rechaza ids sin forma de UUID sin tocar la base', function (): void {
    expect($this->reader->shipmentScope('no-es-uuid'))->toBeNull()
        ->and($this->reader->vehicleCity('123'))->toBeNull()
        ->and($this->reader->planCity('abc'))->toBeNull();
});

it('devuelve null/vacío cuando el envío, vehículo o plan no existe', function (): void {
    $uuid = Str::uuid7()->toString();

    expect($this->reader->shipmentScope($uuid))->toBeNull()
        ->and($this->reader->vehicleCity($uuid))->toBeNull()
        ->and($this->reader->planCity($uuid))->toBeNull()
        ->and($this->reader->orderReferenceCity(null))->toBeNull()
        ->and($this->reader->orderReferenceCity('REF-INEXISTENTE'))->toBeNull()
        ->and($this->reader->orderReferenceNodes(null))->toBe([])
        ->and($this->reader->orderReferenceNodes('REF-INEXISTENTE'))->toBe([]);
});

it('resuelve el alcance de un envío por su id', function (): void {
    $nodeId = Str::uuid7()->toString();
    $shipment = ShipmentRecord::factory()->create([
        'origin_department' => 'la_paz',
        'destination_node_id' => $nodeId,
        'order_reference' => 'ORD-SCOPE-1',
    ]);

    $scope = $this->reader->shipmentScope($shipment->id);

    expect($scope)->toBeArray()
        ->and($scope['city'])->toBe('la_paz')
        ->and($scope['node'])->toBe(strtolower($nodeId))
        ->and($scope['order_reference'])->toBe('ORD-SCOPE-1');
});

it('resuelve ciudad y nodos destino desde una referencia de pedido', function (): void {
    $nodeId = Str::uuid7()->toString();
    ShipmentRecord::factory()->create([
        'origin_department' => 'cochabamba',
        'destination_node_id' => $nodeId,
        'order_reference' => 'ORD-SCOPE-2',
    ]);

    expect($this->reader->orderReferenceCity('ORD-SCOPE-2'))->toBe('cochabamba')
        ->and($this->reader->orderReferenceNodes('ORD-SCOPE-2'))->toContain(strtolower($nodeId));
});
