<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;

/**
 * Paginación del lado SQL (E-02) de "dónde está" un SKU: GET /api/v1/app/warehouse/locations siempre devuelve
 * el envelope `data` + `meta` (este listado siempre paginó). Con `page`/`per_page` el recorte baja a
 * LIMIT/OFFSET y `meta.total` es el COUNT(*) real del mismo filtro; con `cursor` devuelve `next_cursor`.
 * Se omite el middleware de puerta (no hace falta usuario). Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Siembra `$count` ubicaciones del nodo con una fila de inventario (stock > 0) para el mismo SKU, de modo que
 * el join real de `locationsForSku` las devuelva. Devuelve el SKU usado.
 */
function seedSkuLocations(string $node, int $count): string
{
    $sku = 'SKU-PAG-'.Str::upper(Str::random(8));

    for ($i = 0; $i < $count; $i++) {
        $location = WarehouseLocationRecord::factory()->forNode($node)->create();
        DB::table('warehouse_location_inventory')->insert([
            'id' => Str::uuid()->toString(),
            'location_id' => (string) $location->id,
            'node_id' => $node,
            'sku' => $sku,
            'quantity' => 5 + $i,
            'reserved' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $sku;
}

it('pagina en SQL: meta.total = COUNT(*) y la página la recorta LIMIT/OFFSET', function (): void {
    $node = Uuid::generate()->value;
    $sku = seedSkuLocations($node, 7);

    $page1 = $this->getJson("/api/v1/app/warehouse/locations?sku={$sku}&node_id={$node}&page=1&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', 7)
        ->assertJsonCount(5, 'data')
        ->json('data');

    $page2 = $this->getJson("/api/v1/app/warehouse/locations?sku={$sku}&node_id={$node}&page=2&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.total', 7)
        ->assertJsonCount(2, 'data')
        ->json('data');

    $ids1 = collect($page1)->pluck('location_id');
    $ids2 = collect($page2)->pluck('location_id');
    expect($ids1->intersect($ids2))->toBeEmpty();
});

it('modo cursor: trae next_cursor cuando quedan más filas', function (): void {
    $node = Uuid::generate()->value;
    $sku = seedSkuLocations($node, 5);

    $response = $this->getJson("/api/v1/app/warehouse/locations?sku={$sku}&node_id={$node}&cursor=".base64_encode('offset:0').'&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.has_more', true);

    expect($response->json('meta.next_cursor'))->toBeString();
});
