<?php

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Contract\ReturnsWarehouseResolver;
use Logistics\Shipments\Infrastructure\ReadModel\NetworkReturnsWarehouseResolver;

/*
| Resuelve el almacén central de retornos leyendo `network_nodes` en solo lectura (primer nodo de tipo
| central_warehouse, orden estable por code). Degrada a null si no hay ninguno. Contra PostgreSQL
| (base logistics_test).
*/

beforeEach(function (): void {
    $this->resolver = new NetworkReturnsWarehouseResolver(app(ConnectionInterface::class));
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Inserta un nodo de la red con los campos mínimos y devuelve su id. */
function nrwrNode(string $code, string $type): string
{
    $id = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => $code,
        'name' => 'Nodo '.$code,
        'type' => $type,
        'lat' => -16.5,
        'lng' => -68.15,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('implementa el contrato ReturnsWarehouseResolver', function (): void {
    expect($this->resolver)->toBeInstanceOf(ReturnsWarehouseResolver::class);
});

it('devuelve null cuando no hay ningún almacén central', function (): void {
    nrwrNode('NODE-STORE-'.uniqid(), 'store');

    expect($this->resolver->resolve())->toBeNull();
});

it('devuelve el primer almacén central por orden de code', function (): void {
    $second = nrwrNode('WH-ZZZ-'.uniqid(), 'central_warehouse');
    $first = nrwrNode('WH-AAA-'.uniqid(), 'central_warehouse');

    // El orden estable por `code` hace ganar al de code "AAA...", no importa el orden de inserción.
    expect($this->resolver->resolve())->toBe($first)
        ->and($this->resolver->resolve())->not->toBe($second);
});
