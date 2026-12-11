<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Logistics\Warehouse\Infrastructure\ReadModel\WarehouseLayoutCache;

/**
 * Caché del layout 3D (W-068): sirve la forma primitiva, reusa la entrada mientras la generación no cambie, y
 * la invalidación por evento (bump del nodo) fuerza el recálculo. Sin base: store de arreglo en memoria.
 */
function layoutCache(bool $enabled = true): WarehouseLayoutCache
{
    return new WarehouseLayoutCache(new Repository(new ArrayStore), $enabled, 30, 300);
}

it('cachea la forma primitiva y reusa la entrada sin recalcular', function (): void {
    $cache = layoutCache();
    $node = '0190a0b0-0000-7000-8000-00000000aa01';
    $calls = 0;
    $resolver = function () use (&$calls): array {
        $calls++;

        return ['layout' => null, 'bins' => [['location_id' => 'x', 'occupied_qty' => $calls]]];
    };

    $first = $cache->remember($node, $resolver);
    $second = $cache->remember($node, $resolver);

    expect($calls)->toBe(1)
        ->and($second)->toBe($first)
        ->and($first['bins'][0]['occupied_qty'])->toBe(1);
});

it('invalida por evento: al subir la generación del nodo recalcula', function (): void {
    $cache = layoutCache();
    $node = '0190a0b0-0000-7000-8000-00000000aa02';
    $calls = 0;
    $resolver = function () use (&$calls): array {
        $calls++;

        return ['layout' => null, 'bins' => [['n' => $calls]]];
    };

    $cache->remember($node, $resolver);
    $cache->bump($node); // un hecho cambió el layout del nodo
    $fresh = $cache->remember($node, $resolver);

    expect($calls)->toBe(2)
        ->and($fresh['bins'][0]['n'])->toBe(2)
        ->and($cache->generation($node))->toBe(1);
});

it('la generación de un nodo no afecta a otro', function (): void {
    $cache = layoutCache();
    $cache->bump('0190a0b0-0000-7000-8000-00000000aa03');

    expect($cache->generation('0190a0b0-0000-7000-8000-00000000aa03'))->toBe(1)
        ->and($cache->generation('0190a0b0-0000-7000-8000-00000000aa04'))->toBe(0);
});
