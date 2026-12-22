<?php

declare(strict_types=1);

use Commerce\Promotions\Application\Command\ActivatePromotion\ActivatePromotion;
use Commerce\Promotions\Application\Command\CreatePromotion\CreatePromotion;
use Commerce\Promotions\Infrastructure\Persistence\Eloquent\Model\PromotionRecord;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Paginación SQL del listado de promociones (puerta integrations, E-02): el filtro por estado y el
 * recorte LIMIT/OFFSET + COUNT bajan al read store, sin materializar toda la tabla. Verifica que el
 * contrato siga idéntico: sin params → lista completa sin `meta`; con `page`/`per_page` → página +
 * `meta.total` real; con `cursor` → `next_cursor`. Contra PostgreSQL real (logistics_test); sin puerta.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);

    // Tres promociones; el listado ordena por nombre (AAA, BBB, CCC).
    $this->commands->dispatch(new CreatePromotion(name: 'AAA Promo', type: 'percentage_off', value: 1000, code: 'PROMOA'));
    $this->commands->dispatch(new CreatePromotion(name: 'BBB Promo', type: 'percentage_off', value: 1000, code: 'PROMOB'));
    $this->commands->dispatch(new CreatePromotion(name: 'CCC Promo', type: 'percentage_off', value: 1000, code: 'PROMOC'));
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('sin parámetros devuelve la colección completa sin meta', function (): void {
    $this->getJson('/api/v1/integrations/promotions')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonMissingPath('meta');
});

it('con page y per_page devuelve la página correcta con meta.total real', function (): void {
    $this->getJson('/api/v1/integrations/promotions?page=2&per_page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'CCC Promo')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total_pages', 2)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonPath('meta.next_page', null);
});

it('el filtro por estado se cuenta con el mismo WHERE al paginar', function (): void {
    $active = PromotionRecord::query()->where('code', 'PROMOA')->firstOrFail();
    $this->commands->dispatch(new ActivatePromotion((string) $active->getKey()));

    $this->getJson('/api/v1/integrations/promotions?status=active&page=1&per_page=10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'AAA Promo')
        ->assertJsonPath('data.0.status', 'active')
        ->assertJsonPath('meta.total', 1);
});

it('con cursor devuelve la primera página y un next_cursor', function (): void {
    $this->getJson('/api/v1/integrations/promotions?cursor=&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'AAA Promo')
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonMissingPath('meta.total')
        ->assertJsonPath('meta.next_cursor', fn (?string $c): bool => is_string($c) && $c !== '');
});
