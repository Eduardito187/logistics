<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;

/**
 * Paginación por KEYSET de la existencia física por SKU de un nodo (W-026/W-027): se recorre en páginas
 * pasando el último SKU de la página previa, sin OFFSET ni truncación silenciosa. Corre contra logistics_test;
 * skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }

    $this->node = Str::uuid()->toString();
    $this->store = new EloquentWarehouseQueryStore;

    $put = function (string $sku, int $qty, int $reserved): void {
        DB::table('warehouse_location_inventory')->insert([
            'id' => Str::uuid()->toString(),
            'location_id' => Str::uuid()->toString(),
            'node_id' => $this->node,
            'sku' => $sku,
            'quantity' => $qty,
            'reserved' => $reserved,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    // Dos ubicaciones aportan a SKU-A (se suman). El resto, una fila por SKU.
    $put('SKU-A', 10, 2);
    $put('SKU-A', 5, 1);
    $put('SKU-B', 7, 0);
    $put('SKU-C', 3, 0);
    $put('SKU-D', 1, 0);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('recorre todos los SKUs por páginas keyset sin perder ninguno', function (): void {
    $page1 = $this->store->physicalOnHandByNode($this->node, 2);
    expect($page1)->toHaveCount(2)
        ->and($page1[0]['sku'])->toBe('SKU-A')
        // SKU-A agrega las dos ubicaciones: 15 físicas, 3 reservadas.
        ->and($page1[0]['physical_qty'])->toBe(15)
        ->and($page1[0]['reserved'])->toBe(3)
        ->and($page1[1]['sku'])->toBe('SKU-B');

    $page2 = $this->store->physicalOnHandByNode($this->node, 2, $page1[1]['sku']);
    expect($page2)->toHaveCount(2)
        ->and($page2[0]['sku'])->toBe('SKU-C')
        ->and($page2[1]['sku'])->toBe('SKU-D');

    $page3 = $this->store->physicalOnHandByNode($this->node, 2, $page2[1]['sku']);
    expect($page3)->toBe([]);
});
