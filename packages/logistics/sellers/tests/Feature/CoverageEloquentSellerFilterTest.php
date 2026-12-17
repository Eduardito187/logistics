<?php

declare(strict_types=1);

use Logistics\Sellers\Database\Factories\SellerFactory;
use Logistics\Sellers\Domain\Model\Seller;
use Logistics\Sellers\Infrastructure\Persistence\Eloquent\Repository\EloquentSellerRepository;

/**
 * Cobertura del filtro paginado del repositorio Eloquent de sellers (filter / countFilter): filtro por
 * estado, recorte limit/offset y orden por razón social. Ejercita el camino de lectura que alimenta la
 * paginación en SQL. Skip sin PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    $this->repo = new EloquentSellerRepository;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('filtra por estado y cuenta las filas que coinciden', function (): void {
    SellerFactory::new()->create(['legal_name' => 'Activo Uno', 'tax_id' => 'NIT-FLT-A1', 'status' => 'active']);
    SellerFactory::new()->create(['legal_name' => 'Activo Dos', 'tax_id' => 'NIT-FLT-A2', 'status' => 'active']);
    SellerFactory::new()->create(['legal_name' => 'Pausado', 'tax_id' => 'NIT-FLT-S1', 'status' => 'suspended']);

    expect($this->repo->countFilter('active'))->toBe(2)
        ->and($this->repo->countFilter('suspended'))->toBe(1)
        // Sin estado: cuenta todos los sembrados (la base se refresca por test).
        ->and($this->repo->countFilter(null))->toBe(3)
        ->and($this->repo->countFilter(''))->toBe(3);

    $activos = $this->repo->filter('active');
    expect($activos)->toHaveCount(2)
        ->and($activos)->each->toBeInstanceOf(Seller::class);
});

it('recorta por limit/offset manteniendo el orden por razón social', function (): void {
    SellerFactory::new()->create(['legal_name' => 'Comercial Alfa', 'tax_id' => 'NIT-FLT-P1', 'status' => 'active']);
    SellerFactory::new()->create(['legal_name' => 'Comercial Beta', 'tax_id' => 'NIT-FLT-P2', 'status' => 'active']);
    SellerFactory::new()->create(['legal_name' => 'Comercial Gama', 'tax_id' => 'NIT-FLT-P3', 'status' => 'active']);

    // Primera página (orden alfabético): Alfa.
    $pagina1 = $this->repo->filter('active', limit: 1, offset: 0);
    expect($pagina1)->toHaveCount(1)
        ->and($pagina1[0]->legalName())->toBe('Comercial Alfa');

    // Segunda página: Beta.
    $pagina2 = $this->repo->filter('active', limit: 1, offset: 1);
    expect($pagina2)->toHaveCount(1)
        ->and($pagina2[0]->legalName())->toBe('Comercial Beta');
});
