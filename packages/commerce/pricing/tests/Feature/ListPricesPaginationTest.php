<?php

declare(strict_types=1);

use Commerce\Pricing\Application\Command\CreatePriceList\CreatePriceList;
use Commerce\Pricing\Application\Command\SetPrice\SetPrice;
use Commerce\Pricing\Infrastructure\Persistence\Eloquent\Model\PriceListRecord;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Paginación SQL del listado de precios de una lista (puerta channels, E-02): el recorte LIMIT/OFFSET +
 * COUNT baja al read store (los ítems pueden ser de gran volumen), sin materializar todos los precios.
 * Verifica el contrato: sin params → lista completa sin `meta`; con `page`/`per_page` → página +
 * `meta.total` real; con `cursor` → `next_cursor`. Contra PostgreSQL real (logistics_test); sin puerta.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);

    $this->commands->dispatch(new CreatePriceList(name: 'Lista Precios Pag', channel: 'retail', currency: 'BOB'));
    /** @var PriceListRecord $record */
    $record = PriceListRecord::query()->where('name', 'Lista Precios Pag')->firstOrFail();
    $this->priceListId = (string) $record->getKey();

    // Tres ítems; el listado ordena por sku (AAA-1, BBB-2, CCC-3).
    $this->commands->dispatch(new SetPrice(priceListId: $this->priceListId, sku: 'AAA-1', grossAmountCents: 10000));
    $this->commands->dispatch(new SetPrice(priceListId: $this->priceListId, sku: 'BBB-2', grossAmountCents: 20000));
    $this->commands->dispatch(new SetPrice(priceListId: $this->priceListId, sku: 'CCC-3', grossAmountCents: 30000));
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('sin parámetros devuelve la colección completa sin meta', function (): void {
    $this->getJson('/api/v1/channels/pricing/prices?price_list_id='.$this->priceListId)
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonMissingPath('meta');
});

it('con page y per_page devuelve la página correcta con meta.total real', function (): void {
    $this->getJson('/api/v1/channels/pricing/prices?price_list_id='.$this->priceListId.'&page=2&per_page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'CCC-3')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total_pages', 2)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonPath('meta.next_page', null);
});

it('con cursor devuelve la primera página y un next_cursor', function (): void {
    $this->getJson('/api/v1/channels/pricing/prices?price_list_id='.$this->priceListId.'&cursor=&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.sku', 'AAA-1')
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonMissingPath('meta.total')
        ->assertJsonPath('meta.next_cursor', fn (?string $c): bool => is_string($c) && $c !== '');
});
