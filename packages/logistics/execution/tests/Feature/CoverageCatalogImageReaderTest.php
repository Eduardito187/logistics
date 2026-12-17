<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Execution\Infrastructure\ReadModel\CatalogProductImageReader;

/**
 * Cobertura del lector cross-context del catálogo para el fallback de imagen de producto
 * ({@see CatalogProductImageReader}). Lee la tabla `commerce_products` por el query builder (sin acoplar al
 * dominio del catálogo) y resuelve la imagen primaria (menor `position`) del JSON `media`. No caza bugs:
 * ejercita el filtrado de SKUs, la elección de la imagen primaria y los casos sin medios utilizables.
 */
beforeEach(function (): void {
    // nada
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Inserta un producto del catálogo con su SKU canónico y su JSON de medios. */
function coverageInsertCatalogProduct(string $sku, string $mediaJson): void
{
    DB::table('commerce_products')->insert([
        'id' => (string) Str::uuid7(),
        'name' => 'Producto '.$sku,
        'canonical_sku' => $sku,
        'status' => 'published',
        'variants' => '[]',
        'media' => $mediaJson,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function coverageImageReader(): CatalogProductImageReader
{
    return new CatalogProductImageReader(DB::connection());
}

it('devuelve un mapa vacío cuando no se piden SKUs (o vienen en blanco)', function (): void {
    expect(coverageImageReader()->imagesBySku([]))->toBe([])
        ->and(coverageImageReader()->imagesBySku(['', '   ']))->toBe([]);
});

it('resuelve la imagen primaria (menor position) por SKU y recorta el SKU pedido', function (): void {
    coverageInsertCatalogProduct('SKU-TV-55', (string) json_encode([
        ['path' => 'catalog/tv-back.jpg', 'position' => 2],
        ['path' => 'catalog/tv-front.jpg', 'position' => 1],
    ]));

    // El SKU se pide con espacios: el lector lo recorta antes de consultar.
    $images = coverageImageReader()->imagesBySku(['  SKU-TV-55  ']);

    expect($images)->toBe(['SKU-TV-55' => 'catalog/tv-front.jpg']);
});

it('omite los productos sin medios utilizables', function (): void {
    coverageInsertCatalogProduct('SKU-NO-MEDIA', '[]');
    coverageInsertCatalogProduct('SKU-NO-PATH', (string) json_encode([
        ['alt' => 'solo texto'],
        ['path' => '   '],
    ]));

    $images = coverageImageReader()->imagesBySku(['SKU-NO-MEDIA', 'SKU-NO-PATH']);

    expect($images)->toBe([]);
});

it('solo devuelve los SKUs pedidos que existen y tienen imagen', function (): void {
    coverageInsertCatalogProduct('SKU-A', (string) json_encode([['path' => 'catalog/a.jpg', 'position' => 0]]));
    coverageInsertCatalogProduct('SKU-B', (string) json_encode([['path' => 'catalog/b.jpg', 'position' => 0]]));

    // Se piden A y un SKU inexistente: solo vuelve A; B no se pidió.
    $images = coverageImageReader()->imagesBySku(['SKU-A', 'SKU-INEXISTENTE']);

    expect($images)->toBe(['SKU-A' => 'catalog/a.jpg']);
});
