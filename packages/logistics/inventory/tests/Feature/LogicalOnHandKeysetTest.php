<?php

declare(strict_types=1);

use Logistics\Inventory\Infrastructure\Persistence\Eloquent\Model\InventoryLotRecord;
use Logistics\Inventory\Infrastructure\Persistence\Eloquent\ReadStore\EloquentStockQueryStore;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * On-hand LÓGICO por SKU con paginación por KEYSET (P1-10). Antes topaba en `limit(1000)` y truncaba en
 * silencio la reconciliación físico↔lógico; ahora `limit` es el tamaño de página y `afterSku` es el cursor,
 * así que el coordinador recorre TODOS los SKUs sin perder filas. Corre contra logistics_test; skip sin
 * PostgreSQL (la agregación y el keyset usan SQL real).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
});

it('pagina por keyset sin truncar: recorre TODOS los SKUs del almacén en páginas', function (): void {
    $warehouse = Uuid::generate()->value;

    // Cinco SKUs ordenables; el keyset debe recorrerlos todos en páginas de a dos, sin perder el último.
    foreach (['KEY-01', 'KEY-02', 'KEY-03', 'KEY-04', 'KEY-05'] as $sku) {
        InventoryLotRecord::factory()->create([
            'warehouse_id' => $warehouse,
            'sku' => $sku,
            'available_quantity' => 3,
            'reserved_quantity' => 1,
        ]);
    }

    $store = new EloquentStockQueryStore;

    $seen = [];
    $afterSku = null;
    $pages = 0;
    do {
        $page = $store->logicalOnHandByWarehouse($warehouse, 2, $afterSku);
        $pages++;
        foreach ($page as $row) {
            $seen[] = $row['sku'];
        }
        $afterSku = $page === [] ? null : $page[count($page) - 1]['sku'];
    } while (count($page) === 2 && $pages < 10);

    // Los cinco SKUs, en orden ascendente, recorridos en 3 páginas (2+2+1). Nada truncado.
    expect($seen)->toBe(['KEY-01', 'KEY-02', 'KEY-03', 'KEY-04', 'KEY-05']);
});

it('suma todos los dueños (propio + consignación) por SKU en cada fila', function (): void {
    $warehouse = Uuid::generate()->value;
    $seller = Uuid::generate()->value;

    // Mismo SKU, dos dueños: propio (owner null) y consignación (owner = seller). La fila debe sumar ambos.
    InventoryLotRecord::factory()->create([
        'warehouse_id' => $warehouse,
        'sku' => 'OWN-SUM',
        'owner_party_id' => null,
        'available_quantity' => 10,
        'reserved_quantity' => 2,
    ]);
    InventoryLotRecord::factory()->create([
        'warehouse_id' => $warehouse,
        'sku' => 'OWN-SUM',
        'owner_party_id' => $seller,
        'available_quantity' => 5,
        'reserved_quantity' => 3,
    ]);

    $rows = (new EloquentStockQueryStore)->logicalOnHandByWarehouse($warehouse, 1000);

    expect($rows)->toBe([
        ['sku' => 'OWN-SUM', 'on_hand' => 20, 'reserved' => 5, 'available' => 15],
    ]);
});

it('el cursor afterSku salta la primera página y devuelve solo lo posterior', function (): void {
    $warehouse = Uuid::generate()->value;

    foreach (['CUR-A', 'CUR-B', 'CUR-C'] as $sku) {
        InventoryLotRecord::factory()->create([
            'warehouse_id' => $warehouse,
            'sku' => $sku,
            'available_quantity' => 1,
            'reserved_quantity' => 0,
        ]);
    }

    $rows = (new EloquentStockQueryStore)->logicalOnHandByWarehouse($warehouse, 1000, 'CUR-A');

    expect(array_map(static fn (array $r): string => $r['sku'], $rows))->toBe(['CUR-B', 'CUR-C']);
});
