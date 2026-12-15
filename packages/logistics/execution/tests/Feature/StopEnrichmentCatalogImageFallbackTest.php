<?php

declare(strict_types=1);

use Commerce\Catalog\Infrastructure\Persistence\Eloquent\Model\ProductRecord;
use Illuminate\Support\Facades\DB;
use Logistics\Execution\Infrastructure\ReadModel\DbStopEnrichmentReader;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentLineRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

// Fallback READ-SIDE de la imagen de producto (P13): un envío ingresado por SAP no trae la imagen en la
// línea (`product_image_url` null). El enriquecedor de paradas la resuelve del catálogo (commerce/catalog)
// por `canonical_sku`, tomando la imagen primaria (menor `position`). Si el catálogo no tiene imagen para
// ese SKU, queda null (es dato, no código).
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('rellena image_url desde el catálogo cuando la línea del envío no trae imagen (envío de SAP)', function (): void {
    $shipment = ShipmentRecord::factory()->create();

    ShipmentLineRecord::factory()->withoutPresentation()->create([
        'shipment_id' => $shipment->id,
        'sku' => 'SAP-SKU-001',
    ]);

    ProductRecord::factory()->create([
        'canonical_sku' => 'SAP-SKU-001',
        'media' => [
            ['path' => 'catalog/sap-sku-001/secundaria.jpg', 'alt' => '', 'position' => 2],
            ['path' => 'catalog/sap-sku-001/primaria.jpg', 'alt' => '', 'position' => 0],
        ],
    ]);

    $enrichment = (new DbStopEnrichmentReader(DB::connection()))->forShipmentIds([(string) $shipment->id]);
    $items = $enrichment[(string) $shipment->id]['items'];

    expect($items)->toHaveCount(1)
        ->and($items[0]['sku'])->toBe('SAP-SKU-001')
        // Toma la imagen PRIMARIA (position 0), no la secundaria.
        ->and($items[0]['image_url'])->toBe('catalog/sap-sku-001/primaria.jpg');
});

it('no pisa la imagen de la línea cuando ésta ya trae product_image_url', function (): void {
    $shipment = ShipmentRecord::factory()->create();

    ShipmentLineRecord::factory()->create([
        'shipment_id' => $shipment->id,
        'sku' => 'SAP-SKU-002',
        'product_image_url' => 'https://origen/propia.jpg',
    ]);

    ProductRecord::factory()->create([
        'canonical_sku' => 'SAP-SKU-002',
        'media' => [['path' => 'catalog/sap-sku-002/primaria.jpg', 'alt' => '', 'position' => 0]],
    ]);

    $enrichment = (new DbStopEnrichmentReader(DB::connection()))->forShipmentIds([(string) $shipment->id]);
    $items = $enrichment[(string) $shipment->id]['items'];

    expect($items[0]['image_url'])->toBe('https://origen/propia.jpg');
});

it('deja image_url en null si el catálogo tampoco tiene imagen para el SKU', function (): void {
    $shipment = ShipmentRecord::factory()->create();

    ShipmentLineRecord::factory()->withoutPresentation()->create([
        'shipment_id' => $shipment->id,
        'sku' => 'SAP-SKU-003',
    ]);

    // Producto en catálogo pero SIN medios.
    ProductRecord::factory()->create(['canonical_sku' => 'SAP-SKU-003', 'media' => []]);

    $enrichment = (new DbStopEnrichmentReader(DB::connection()))->forShipmentIds([(string) $shipment->id]);
    $items = $enrichment[(string) $shipment->id]['items'];

    expect($items[0]['image_url'])->toBeNull();
});
