<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Paginación obligatoria del lado SQL (E-02) de los listados de abastecimiento: con `page`/`per_page` el
 * recorte baja a LIMIT/OFFSET y `meta.total` es el COUNT(*) real con los mismos filtros, no un conteo en
 * memoria. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina órdenes de abastecimiento en SQL filtradas por origen (total exacto por el filtro)', function (): void {
    $origin = Uuid::generate()->value;
    $destination = Uuid::generate()->value;

    for ($i = 0; $i < 7; $i++) {
        $this->postJson('/api/v1/integrations/replenishment/supply-orders', [
            'origin_node_id' => $origin,
            'destination_node_id' => $destination,
            'lines' => [['sku' => 'DIS-PAG-'.$i, 'quantity' => 1]],
        ])->assertStatus(202);
    }

    $this->getJson("/api/v1/integrations/replenishment/supply-orders?origin_node_id={$origin}&page=2&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.total', 7)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.next_page', null)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonCount(2, 'data');
});

it('pagina órdenes de recojo en SQL filtradas por nodo de consolidación (total exacto por el filtro)', function (): void {
    $hub = Uuid::generate()->value;

    for ($i = 0; $i < 7; $i++) {
        $this->postJson('/api/v1/integrations/replenishment/collection-orders', [
            'consolidation_node_id' => $hub,
            'pickups' => [['node_id' => Uuid::generate()->value]],
        ])->assertStatus(202);
    }

    $this->getJson("/api/v1/integrations/replenishment/collection-orders?consolidation_node_id={$hub}&page=2&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.total', 7)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.next_page', null)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonCount(2, 'data');
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    $origin = Uuid::generate()->value;
    $this->postJson('/api/v1/integrations/replenishment/supply-orders', [
        'origin_node_id' => $origin,
        'destination_node_id' => Uuid::generate()->value,
        'lines' => [['sku' => 'DIS-NOPAG', 'quantity' => 1]],
    ])->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/supply-orders?origin_node_id={$origin}")
        ->assertOk()
        ->assertJsonMissingPath('meta')
        ->assertJsonCount(1, 'data');
});
