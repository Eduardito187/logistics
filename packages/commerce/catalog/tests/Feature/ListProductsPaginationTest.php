<?php

declare(strict_types=1);

use Commerce\Catalog\Application\Command\DraftProduct\DraftProduct;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Paginación SQL del listado de productos (puerta channels, E-02): el recorte baja a LIMIT/OFFSET + COUNT
 * en el read store, no se materializa la colección completa. Verifica que el contrato de respuesta siga
 * idéntico: sin params → lista completa sin `meta`; con `page`/`per_page` → página + `meta.total` real;
 * con `cursor` → `next_cursor`. Contra PostgreSQL real (logistics_test); se omite la puerta.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);

    // Tres productos; el listado ordena por nombre (AAA, BBB, CCC).
    $this->commands->dispatch(new DraftProduct('AAA Producto', 'sku-pag-a'));
    $this->commands->dispatch(new DraftProduct('BBB Producto', 'sku-pag-b'));
    $this->commands->dispatch(new DraftProduct('CCC Producto', 'sku-pag-c'));
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('sin parámetros devuelve la colección completa sin meta', function (): void {
    $this->getJson('/api/v1/channels/catalog/products')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonMissingPath('meta');
});

it('con page y per_page devuelve la página correcta con meta.total real', function (): void {
    $this->getJson('/api/v1/channels/catalog/products?page=2&per_page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.canonical_sku', 'SKU-PAG-C')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total_pages', 2)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonPath('meta.next_page', null);
});

it('con cursor devuelve la primera página y un next_cursor', function (): void {
    $this->getJson('/api/v1/channels/catalog/products?cursor=&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.canonical_sku', 'SKU-PAG-A')
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonMissingPath('meta.total')
        ->assertJsonPath('meta.next_cursor', fn (?string $c): bool => is_string($c) && $c !== '');
});
