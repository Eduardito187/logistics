<?php

declare(strict_types=1);

use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierFactory;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Model\CarrierRecord;

/**
 * Paginación del lado SQL (E-02) del listado de transportistas (GET /api/v1/app/carriers, sin alcance): con
 * `page`/`per_page` el recorte baja a LIMIT/OFFSET y `meta.total` es el COUNT(*) real, no el tamaño de página;
 * con `cursor` devuelve `next_cursor`. Sin parámetros, la colección completa sin `meta` (contrato histórico).
 * Se omite el middleware (incluido el alcance por transportista) para ejercitar la rama SQL de la oficina.
 * Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina transportistas en SQL: meta.total = COUNT(*) y la página la recorta LIMIT/OFFSET', function (): void {
    CarrierFactory::new()->count(7)->create();

    $total = CarrierRecord::query()->count();
    expect($total)->toBeGreaterThanOrEqual(7);

    $page1 = $this->getJson('/api/v1/app/carriers?page=1&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', $total)
        ->assertJsonCount(5, 'data')
        ->json('data');

    $page2Ids = collect($this->getJson('/api/v1/app/carriers?page=2&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.total', $total)
        ->json('data'))->pluck('id');

    expect(collect($page1)->pluck('id')->intersect($page2Ids))->toBeEmpty();
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    CarrierFactory::new()->create();

    $this->getJson('/api/v1/app/carriers')
        ->assertOk()
        ->assertJsonMissingPath('meta');
});

it('modo cursor: trae next_cursor cuando quedan más filas', function (): void {
    CarrierFactory::new()->count(3)->create();

    $response = $this->getJson('/api/v1/app/carriers?cursor='.base64_encode('offset:0').'&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.has_more', true);

    expect($response->json('meta.next_cursor'))->toBeString();
});
