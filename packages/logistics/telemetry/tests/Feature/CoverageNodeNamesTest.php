<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Logistics\Network\Database\Factories\NodeFactory;
use Logistics\Telemetry\Presentation\Filament\Support\NodeNames;

/**
 * Cobertura del helper de presentación NodeNames (telemetría): resuelve el NOMBRE de un nodo de la red a
 * partir de su UUID, cacheado con TTL para evitar el N+1. Se verifica el mapa id→nombre y la resolución de
 * una etiqueta puntual (y el null para un id inexistente).
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    // El mapa se memoiza en caché; se limpia para que cada test parta de datos frescos.
    Cache::forget('admin:node-names:telemetry');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('arma el mapa id→nombre de los nodos de la red', function (): void {
    $node = NodeFactory::new()->create();

    $options = NodeNames::options();

    expect($options)->toHaveKey((string) $node->id)
        ->and($options[(string) $node->id])->toBe($node->name);
});

it('resuelve el nombre de un nodo por su id y devuelve null si no existe', function (): void {
    $node = NodeFactory::new()->create();

    expect(NodeNames::label((string) $node->id))->toBe($node->name)
        ->and(NodeNames::label('0192aaaa-bbbb-7ccc-8ddd-eeeeeeeeeeff'))->toBeNull();
});
