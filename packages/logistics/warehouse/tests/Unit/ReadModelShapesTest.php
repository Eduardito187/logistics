<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\ReadModel\LocationInventoryView;
use Logistics\Warehouse\Application\ReadModel\LocationView;
use Logistics\Warehouse\Application\ReadModel\PickLocationView;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;

/**
 * Las formas primitivas de los ReadModels son el contrato que leerán 3.2 (picking) y la API; se fijan acá.
 */
it('LocationView hace round-trip fila → toArray', function (): void {
    $row = ['id' => 'loc-1', 'node_id' => 'node-1', 'code' => 'A-01-01-A', 'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'active' => true];

    expect(LocationView::fromRow($row)->toArray())->toBe($row);
});

it('SkuLocationView hace round-trip fila → toArray', function (): void {
    $row = ['location_id' => 'loc-1', 'node_id' => 'node-1', 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'quantity' => 12];

    expect(SkuLocationView::fromRow($row)->toArray())->toBe($row);
});

it('LocationInventoryView hace round-trip fila → toArray', function (): void {
    $row = ['location_id' => 'loc-1', 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'quantity' => 12];

    expect(LocationInventoryView::fromRow($row)->toArray())->toBe($row);
});

it('PickLocationView hace round-trip fila → toArray', function (): void {
    $row = ['location_id' => 'loc-1', 'node_id' => 'node-1', 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'quantity' => 12, 'reserved' => 4, 'available' => 8];

    expect(PickLocationView::fromRow($row)->toArray())->toBe($row);
});
