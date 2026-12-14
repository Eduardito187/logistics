<?php

declare(strict_types=1);

use Logistics\Sellers\Application\Command\RegisterSeller\RegisterSeller;
use Logistics\Sellers\Infrastructure\Persistence\Eloquent\Model\SellerRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Paginación obligatoria del lado SQL (E-02) del listado de sellers: con `page`/`per_page` el recorte baja
 * a LIMIT/OFFSET y `meta.total` es el COUNT(*) real, no el tamaño de página. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina sellers en SQL: meta.total = COUNT(*) y la página la recorta LIMIT/OFFSET', function (): void {
    for ($i = 0; $i < 7; $i++) {
        $this->commands->dispatch(new RegisterSeller(
            legalName: 'Seller Paginación '.$i,
            taxId: 'NIT-SPAG-'.Uuid::generate()->value,
            contactName: 'Contacto '.$i,
            email: "spag{$i}@dismac.test",
            phone: null,
        ));
    }

    $total = SellerRecord::query()->count();
    expect($total)->toBeGreaterThanOrEqual(7);

    $page1 = $this->getJson('/api/v1/integrations/sellers?page=1&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', $total)
        ->assertJsonCount(5, 'data')
        ->json('data');

    $page2Ids = collect($this->getJson('/api/v1/integrations/sellers?page=2&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.total', $total)
        ->json('data'))->pluck('id');

    expect(collect($page1)->pluck('id')->intersect($page2Ids))->toBeEmpty();
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    $this->commands->dispatch(new RegisterSeller(
        legalName: 'Seller Sin Paginar',
        taxId: 'NIT-SNOPAG-'.Uuid::generate()->value,
        contactName: 'Contacto',
        email: 'snopag@dismac.test',
        phone: null,
    ));

    $this->getJson('/api/v1/integrations/sellers')
        ->assertOk()
        ->assertJsonMissingPath('meta');
});
