<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Event\DomainEvent;
use Logistics\Warehouse\Domain\Event\PickReserved;
use Logistics\Warehouse\Domain\Event\ProductLocated;
use Logistics\Warehouse\Infrastructure\Outbox\WarehouseLayoutCacheInvalidator;
use Logistics\Warehouse\Infrastructure\ReadModel\WarehouseLayoutCache;

/**
 * El invalidador de la caché del layout (W-068) sube la generación del nodo SOLO ante hechos que cambian su
 * layout, extrayendo el `node_id` del payload del evento. No necesita base: store de arreglo en memoria.
 */
function invalidatorEnv(): array
{
    $cache = new WarehouseLayoutCache(new Repository(new ArrayStore), true, 30, 300);

    return [$cache, new WarehouseLayoutCacheInvalidator($cache)];
}

function outboxMessageFor(DomainEvent $event): OutboxMessage
{
    return OutboxMessage::fromDomainEvent($event, 'warehouse.location', new DateTimeImmutable);
}

it('sube la generación del nodo ante un hecho que cambia el layout', function (): void {
    [$cache, $invalidator] = invalidatorEnv();
    $node = '0190a0b0-0000-7000-8000-0000000000b1';

    $invalidator->observe(outboxMessageFor(new ProductLocated(
        aggregateId: '0190a0b0-0000-7000-8000-0000000000c1',
        locationId: '0190a0b0-0000-7000-8000-0000000000d1',
        nodeId: $node,
        sku: 'SKU-1',
        quantity: 5,
    )));

    expect($cache->generation($node))->toBe(1);
});

it('ignora hechos que no cambian el layout (reserva de pick)', function (): void {
    [$cache, $invalidator] = invalidatorEnv();
    $node = '0190a0b0-0000-7000-8000-0000000000b2';

    $invalidator->observe(outboxMessageFor(new PickReserved(
        aggregateId: '0190a0b0-0000-7000-8000-0000000000c2',
        locationId: '0190a0b0-0000-7000-8000-0000000000d2',
        nodeId: $node,
        sku: 'SKU-2',
        quantity: 2,
        reservedAfter: 2,
        availableAfter: 8,
    )));

    expect($cache->generation($node))->toBe(0);
});
