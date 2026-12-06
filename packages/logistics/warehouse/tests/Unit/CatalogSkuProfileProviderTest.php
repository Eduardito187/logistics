<?php

declare(strict_types=1);

use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Domain\Service\SlottingPolicy;
use Logistics\Warehouse\Domain\ValueObject\BinCandidate;
use Logistics\Warehouse\Infrastructure\Slotting\CatalogSkuProfileProvider;

/**
 * QueryBus de prueba: devuelve la lista de velocidades dada, o lanza para simular inventory no disponible.
 *
 * @param list<SkuVelocityView> $views
 */
function velocityQueryBus(array $views, bool $throws = false): QueryBus
{
    return new class($views, $throws) implements QueryBus
    {
        /** @param list<SkuVelocityView> $views */
        public function __construct(private array $views, private bool $throws) {}

        public function ask(Query $query): mixed
        {
            if ($this->throws) {
                throw new RuntimeException('inventory no disponible');
            }

            return $this->views;
        }
    };
}

it('mapea la clase de rotación A desde la velocidad de inventory', function (): void {
    $provider = new CatalogSkuProfileProvider(velocityQueryBus([
        new SkuVelocityView('SKU-1', 100, 5, 'A', 80.0),
        new SkuVelocityView('SKU-2', 10, 2, 'C', 5.0),
    ]));

    $profile = $provider->profileFor('SKU-1', '0190a0b0-0000-7000-8000-0000000000aa');

    expect($profile->velocityClass)->toBe('A')
        ->and($profile->isFastMoving())->toBeTrue();
});

it('devuelve clase null cuando el SKU no tuvo salida en el rango', function (): void {
    $provider = new CatalogSkuProfileProvider(velocityQueryBus([
        new SkuVelocityView('OTHER', 100, 5, 'A', 80.0),
    ]));

    expect($provider->profileFor('SKU-1')->velocityClass)->toBeNull();
});

it('degrada a clase null (sin romper) si la consulta de velocidad falla', function (): void {
    $provider = new CatalogSkuProfileProvider(velocityQueryBus([], throws: true));

    $profile = $provider->profileFor('SKU-1');

    expect($profile->velocityClass)->toBeNull()
        ->and($profile->isFastMoving())->toBeFalse();
});

it('con clase A la política de slotting prioriza el bin más cercano a la salida', function (): void {
    $provider = new CatalogSkuProfileProvider(velocityQueryBus([
        new SkuVelocityView('SKU-1', 100, 5, 'A', 80.0),
    ]));
    $profile = $provider->profileFor('SKU-1');

    $ranked = (new SlottingPolicy)->rank($profile, 1, [
        new BinCandidate('loc-FAR', 'FAR', 'path FAR', 80.0, null, null, false),
        new BinCandidate('loc-NEAR', 'NEAR', 'path NEAR', 3.0, null, null, false),
    ]);

    expect($ranked[0]->code)->toBe('NEAR')
        ->and($ranked[0]->reason)->toContain('Closest to dispatch');
});
