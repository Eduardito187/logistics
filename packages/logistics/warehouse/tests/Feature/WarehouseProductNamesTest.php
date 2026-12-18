<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;

/**
 * Resolvedor de nombres de producto del contexto warehouse (P1-11). Verifica que `labels()` resuelva EN LOTE
 * por WHERE IN del set pedido (un solo viaje a BD, sin bucle por SKU ni full-scan), que degrade al SKU solo
 * cuando no hay nombre y que `label()` delegue y cachee por SKU. Corre contra logistics_test; skip sin
 * PostgreSQL (lee `shipment_lines` real cross-context).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
});

/** Inserta una línea de envío con su nombre denormalizado (fuente del nombre en warehouse). */
function whNamesShipmentLine(string $sku, string $productName): void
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

it('resuelve etiquetas en lote y degrada al SKU cuando no hay nombre', function (): void {
    $known = 'WHP-KNOWN-'.Str::upper(Str::random(4));
    $unknown = 'WHP-NONE-'.Str::upper(Str::random(4));

    whNamesShipmentLine($known, 'Washing machine');

    $labels = WarehouseProductNames::labels([$known, $unknown]);

    expect($labels)->toBe([
        $known => "Washing machine ({$known})",
        $unknown => $unknown, // sin nombre → SKU solo, nunca vacío ni "bulto"
    ]);
});

it('label() delega en el lote y cachea por SKU', function (): void {
    $sku = 'WHP-ONE-'.Str::upper(Str::random(4));
    whNamesShipmentLine($sku, 'Microwave oven');

    expect(WarehouseProductNames::label($sku))->toBe("Microwave oven ({$sku})")
        ->and(Cache::has('admin:product-name:warehouse:'.$sku))->toBeTrue();
});

it('con lista vacía o SKUs en blanco no devuelve nada; label() en blanco da "Unknown product"', function (): void {
    expect(WarehouseProductNames::labels([]))->toBe([])
        ->and(WarehouseProductNames::labels(['', '  ']))->toBe([])
        ->and(WarehouseProductNames::label(''))->toBe(__('Unknown product'));
});
