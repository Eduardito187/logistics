<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Inventory\Presentation\Filament\Support\InventoryProductNames;

/**
 * Resolvedor de nombres de producto del contexto inventory (P0-3). Verifica que `labels()` resuelva EN LOTE
 * por WHERE IN del set pedido (sin full-scan), que el catálogo de commerce pise al respaldo de las líneas de
 * envío, que degrade al SKU solo cuando no hay nombre, y que cachee por SKU. Corre contra logistics_test;
 * skip sin PostgreSQL (lee tablas reales cross-context).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
});

/** Inserta una línea de envío con su nombre denormalizado (respaldo del nombre). */
function invNamesShipmentLine(string $sku, string $productName): void
{
    DB::table('shipment_lines')->insert([
        'id' => (string) Str::uuid7(),
        'shipment_id' => (string) Str::uuid7(),
        'sku' => $sku,
        'product_name' => $productName,
        'quantity' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** Inserta un producto del catálogo de commerce (nombre autoritativo). */
function invNamesCatalogProduct(string $sku, string $name): void
{
    DB::table('commerce_products')->insert([
        'id' => (string) Str::uuid7(),
        'name' => $name,
        'canonical_sku' => $sku,
        'status' => 'published',
        'variants' => '[]',
        'media' => '[]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('resuelve en lote: commerce pisa al respaldo, el respaldo sirve y lo desconocido degrada al SKU', function (): void {
    $both = 'INP-BOTH-'.Str::upper(Str::random(4));
    $lineOnly = 'INP-LINE-'.Str::upper(Str::random(4));
    $unknown = 'INP-NONE-'.Str::upper(Str::random(4));

    invNamesShipmentLine($both, 'Backup name');
    invNamesCatalogProduct($both, 'Catalog name');
    invNamesShipmentLine($lineOnly, 'Only in line');

    $labels = InventoryProductNames::labels([$both, $lineOnly, $unknown]);

    expect($labels)->toBe([
        $both => "Catalog name ({$both})",   // commerce (autoritativo) pisa al respaldo
        $lineOnly => "Only in line ({$lineOnly})",
        $unknown => $unknown,                 // sin nombre → SKU solo, nunca vacío ni "bulto"
    ]);
});

it('label() delega en el lote y cachea por SKU', function (): void {
    $sku = 'INP-ONE-'.Str::upper(Str::random(4));
    invNamesCatalogProduct($sku, 'Single product');

    expect(InventoryProductNames::label($sku))->toBe("Single product ({$sku})")
        ->and(Cache::has('admin:inventory-product-name:'.$sku))->toBeTrue();
});

it('con lista vacía o SKUs en blanco no consulta ni devuelve nada', function (): void {
    expect(InventoryProductNames::labels([]))->toBe([])
        ->and(InventoryProductNames::labels(['', '   ']))->toBe([]);
});
