<?php

declare(strict_types=1);

use Commerce\Pricing\Application\Command\CreatePriceList\CreatePriceList;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Paginación SQL del listado de listas de precios (puerta integrations, E-02): el filtro por canal y el
 * recorte LIMIT/OFFSET + COUNT bajan al read store, sin materializar toda la tabla. Verifica que el
 * contrato siga idéntico: sin params → lista completa sin `meta`; con `page`/`per_page` → página +
 * `meta.total` real; con `cursor` → `next_cursor`. Contra PostgreSQL real (logistics_test); sin puerta.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);

    // Tres listas retail; el listado ordena por nombre (AAA, BBB, CCC).
    $this->commands->dispatch(new CreatePriceList(name: 'AAA Lista', channel: 'retail', currency: 'BOB'));
    $this->commands->dispatch(new CreatePriceList(name: 'BBB Lista', channel: 'retail', currency: 'BOB'));
    $this->commands->dispatch(new CreatePriceList(name: 'CCC Lista', channel: 'retail', currency: 'BOB'));
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('sin parámetros devuelve la colección completa sin meta', function (): void {
    $this->getJson('/api/v1/integrations/pricing/price-lists')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonMissingPath('meta');
});

it('con page y per_page devuelve la página correcta con meta.total real', function (): void {
    $this->getJson('/api/v1/integrations/pricing/price-lists?page=2&per_page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'CCC Lista')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total_pages', 2)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonPath('meta.next_page', null);
});

it('el filtro por canal se cuenta con el mismo WHERE al paginar', function (): void {
    $this->commands->dispatch(new CreatePriceList(name: 'ZZZ Mayorista', channel: 'b2b', currency: 'BOB'));

    $this->getJson('/api/v1/integrations/pricing/price-lists?channel=b2b&page=1&per_page=10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'ZZZ Mayorista')
        ->assertJsonPath('data.0.channel', 'b2b')
        ->assertJsonPath('meta.total', 1);
});

it('con cursor devuelve la primera página y un next_cursor', function (): void {
    $this->getJson('/api/v1/integrations/pricing/price-lists?cursor=&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'AAA Lista')
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonMissingPath('meta.total')
        ->assertJsonPath('meta.next_cursor', fn (?string $c): bool => is_string($c) && $c !== '');
});
