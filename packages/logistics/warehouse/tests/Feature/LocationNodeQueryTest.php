<?php

declare(strict_types=1);

use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Application\Query\GetLocationNode\GetLocationNode;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;

/**
 * Lado de lectura del nodo de una ubicación que usa el alcance por ciudad/nodo del WMS de campo por el
 * QueryBus del propio contexto, en vez de leer `warehouse_locations` suelto desde el borde HTTP.
 */
beforeEach(function (): void {
    // El guardia de abajo salta la suite si no hay PostgreSQL real.
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('devuelve el nodo al que pertenece una ubicación', function (): void {
    $node = Uuid::generate()->value;
    $location = WarehouseLocationRecord::factory()->forNode($node)->create();

    expect(app(QueryBus::class)->ask(new GetLocationNode((string) $location->id)))->toBe($node);
});

it('devuelve null si la ubicación no existe', function (): void {
    expect(app(QueryBus::class)->ask(new GetLocationNode(Uuid::generate()->value)))->toBeNull();
});
