<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\ReadModel\BinCellView;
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

it('SkuLocationView hace round-trip fila → toArray (con ruta y coordenadas del bin, OLA VI)', function (): void {
    $row = [
        'location_id' => 'loc-1', 'node_id' => 'node-1', 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'quantity' => 12,
        'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'path_label' => 'A · 01 · 01 · A',
        'pos_x' => 1.5, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 0.8, 'dim_d' => 1.2, 'dim_h' => 0.5,
    ];

    expect(SkuLocationView::fromRow($row)->toArray())->toBe($row);
});

it('SkuLocationView tolera coordenadas nulas (ubicación sin mapear espacialmente)', function (): void {
    $row = [
        'location_id' => 'loc-2', 'node_id' => 'node-1', 'code' => 'B-02-01-A', 'sku' => 'SKU-2', 'quantity' => 3,
        'zone' => 'B', 'aisle' => '02', 'rack' => '01', 'bin' => 'A', 'path_label' => 'B · 02 · 01 · A',
        'pos_x' => null, 'pos_y' => null, 'pos_z' => null, 'dim_w' => null, 'dim_d' => null, 'dim_h' => null,
    ];

    expect(SkuLocationView::fromRow($row)->toArray())->toBe($row);
});

it('LocationInventoryView hace round-trip fila → toArray', function (): void {
    $row = ['location_id' => 'loc-1', 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'quantity' => 12];

    expect(LocationInventoryView::fromRow($row)->toArray())->toBe($row);
});

it('PickLocationView hace round-trip fila → toArray', function (): void {
    // La vista suma lote/serie/vencimiento (FEFO, W-003): el round-trip los incluye (null cuando no hay seguimiento).
    $row = ['location_id' => 'loc-1', 'node_id' => 'node-1', 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'lot' => null, 'serial' => null, 'expires_at' => null, 'quantity' => 12, 'reserved' => 4, 'available' => 8];

    expect(PickLocationView::fromRow($row)->toArray())->toBe($row);
});

it('BinCellView hace round-trip fila → toArray con el contenido del bin (cajas del 3D, OLA VI)', function (): void {
    $row = [
        'location_id' => 'loc-1', 'code' => 'A-01-01-A', 'path_label' => 'A · 01 · 01 · A',
        'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'kind' => 'rack',
        'pos_x' => 1.5, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.2, 'dim_h' => 1.5,
        'max_weight_kg' => 500.0, 'max_volume_m3' => 1.8, 'occupied_qty' => 24, 'distinct_skus' => 2, 'used_volume_m3' => null,
        'rotation_class' => 'A', 'oldest_stock_at' => '2026-11-10T08:30:00+00:00',
        'contents' => [
            ['sku' => 'SKU-1', 'name' => 'Microondas 20L', 'qty' => 12, 'l_cm' => 45.0, 'w_cm' => 35.0, 'h_cm' => 28.0],
            ['sku' => 'SKU-2', 'name' => 'Licuadora', 'qty' => 6, 'l_cm' => null, 'w_cm' => null, 'h_cm' => null],
        ],
    ];

    expect(BinCellView::fromRow($row)->toArray())->toBe($row);
});

it('BinCellView deja rotación y antigüedad nulas cuando la fila no las trae (heatmaps, frente A2)', function (): void {
    $row = [
        'location_id' => 'loc-3', 'code' => 'C-03-01-A', 'path_label' => 'C · 03 · 01 · A',
        'zone' => 'C', 'aisle' => '03', 'rack' => '01', 'bin' => 'A', 'kind' => 'rack',
        'pos_x' => null, 'pos_y' => null, 'pos_z' => null, 'dim_w' => null, 'dim_d' => null, 'dim_h' => null,
        'max_weight_kg' => null, 'max_volume_m3' => null, 'occupied_qty' => 0, 'distinct_skus' => 0, 'used_volume_m3' => null,
    ];

    $array = BinCellView::fromRow($row)->toArray();

    expect($array['rotation_class'])->toBeNull()
        ->and($array['oldest_stock_at'])->toBeNull();
});

it('BinCellView usa contenido vacío cuando la fila no trae `contents` (bin sin colocar)', function (): void {
    $row = [
        'location_id' => 'loc-2', 'code' => 'B-02-01-A', 'path_label' => 'B · 02 · 01 · A',
        'zone' => 'B', 'aisle' => '02', 'rack' => '01', 'bin' => 'A', 'kind' => 'cabinet',
        'pos_x' => null, 'pos_y' => null, 'pos_z' => null, 'dim_w' => null, 'dim_d' => null, 'dim_h' => null,
        'max_weight_kg' => null, 'max_volume_m3' => null, 'occupied_qty' => 0, 'distinct_skus' => 0, 'used_volume_m3' => null,
    ];

    expect(BinCellView::fromRow($row)->toArray()['contents'])->toBe([]);
});
