<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentCollectionOrderRepository;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentSupplyOrderRepository;

/**
 * Cobertura de las implementaciones Eloquent de los repositorios de reabastecimiento (Patrón 5 del brief):
 * round-trip real contra la BD (save → findById → all → filter → countFilter) y el correlativo humano
 * (`COL-`/`REP-`). Nodos como UUID válido (columnas uuid, un no-UUID revienta 22P02).
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** UUID de nodo de consolidación/origen/destino (las columnas son uuid). */
const NODE_HUB = '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee0001';
const NODE_DEST = '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee0002';

it('guarda y recupera una orden de recojo con el repositorio Eloquent', function (): void {
    $repo = new EloquentCollectionOrderRepository;

    expect($repo->nextReference())->toBe('COL-000001');

    $id = $repo->nextIdentity();
    $order = CollectionOrder::create(
        $id,
        'COL-000001',
        [PickupPoint::of('node-a', -17.0, -63.0, 'Av. 1'), PickupPoint::of('node-b')],
        NODE_HUB,
    );
    $repo->save($order);

    $found = $repo->findById($id);
    expect($found)->toBeInstanceOf(CollectionOrder::class)
        ->and($repo->findById(CollectionOrderId::generate()))->toBeNull()
        ->and($repo->all())->toHaveCount(1)
        ->and($repo->filter(null, null))->toHaveCount(1)
        ->and($repo->filter('draft', NODE_HUB, 10, 0))->toHaveCount(1)
        ->and($repo->filter('dispatched', null))->toHaveCount(0)
        ->and($repo->countFilter(null, NODE_HUB))->toBe(1)
        ->and($repo->countFilter('dispatched', null))->toBe(0);

    // El siguiente correlativo avanza al ver una referencia existente.
    expect($repo->nextReference())->toBe('COL-000002');
});

it('guarda y recupera una orden de abastecimiento con el repositorio Eloquent', function (): void {
    $repo = new EloquentSupplyOrderRepository;

    expect($repo->nextReference())->toBe('REP-000001');

    $id = $repo->nextIdentity();
    $order = SupplyOrder::create(
        $id,
        'REP-000001',
        NODE_HUB,
        NODE_DEST,
        [SupplyLine::of('DIS-1', 10), SupplyLine::of('DIS-2', 5)],
    );
    $repo->save($order);

    $found = $repo->findById($id);
    expect($found)->toBeInstanceOf(SupplyOrder::class)
        ->and($repo->findById(SupplyOrderId::generate()))->toBeNull()
        ->and($repo->all())->toHaveCount(1)
        ->and($repo->filter(null, null))->toHaveCount(1)
        ->and($repo->filter('draft', NODE_HUB, 10, 0))->toHaveCount(1)
        ->and($repo->filter('dispatched', null))->toHaveCount(0)
        ->and($repo->countFilter(null, NODE_HUB))->toBe(1)
        ->and($repo->countFilter('dispatched', null))->toBe(0);

    expect($repo->nextReference())->toBe('REP-000002');
});
