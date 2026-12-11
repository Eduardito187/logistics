<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Event\DomainEvent;
use Logistics\Warehouse\Domain\Event\LocationActivated;
use Logistics\Warehouse\Domain\Event\ProductLocated;
use Logistics\Warehouse\Domain\Event\StockTransferred;
use Logistics\Warehouse\Infrastructure\Realtime\BroadcastWarehouseSceneUpdated;
use Logistics\Warehouse\Infrastructure\Realtime\WarehouseSceneRealtimeObserver;

/**
 * El observador de la escena (RT-001) encola `warehouse.scene_updated` por nodo cuando un hecho cambia los
 * bins/stock/picking de ese nodo. No toca la base; se prueba con el job encolado (Bus::fake).
 */
function sceneOutboxMessage(DomainEvent $event): OutboxMessage
{
    return OutboxMessage::fromDomainEvent($event, 'warehouse.location', new DateTimeImmutable);
}

function withSceneRealtime(callable $test): void
{
    // Transporte de sockets activo (driver no inerte) y tiempo real del almacén encendido.
    config(['broadcasting.default' => 'pusher', 'logistics-warehouse.realtime.enabled' => true]);
    Bus::fake();
    $test();
}

it('encola la señal de escena para el nodo ante un hecho que cambia sus bins', function (): void {
    withSceneRealtime(function (): void {
        $node = '0190a0b0-0000-7000-8000-0000000000e1';

        (new WarehouseSceneRealtimeObserver)->observe(sceneOutboxMessage(new ProductLocated(
            aggregateId: '0190a0b0-0000-7000-8000-0000000000f1',
            locationId: '0190a0b0-0000-7000-8000-0000000000a1',
            nodeId: $node,
            sku: 'SKU-1',
            quantity: 5,
        )));

        Bus::assertDispatched(
            BroadcastWarehouseSceneUpdated::class,
            fn (BroadcastWarehouseSceneUpdated $job): bool => $job->nodeId === $node && $job->reason === 'warehouse.product_located',
        );
    });
});

it('avisa a los DOS nodos de una transferencia de stock', function (): void {
    withSceneRealtime(function (): void {
        $origin = '0190a0b0-0000-7000-8000-0000000000e2';
        $destination = '0190a0b0-0000-7000-8000-0000000000e3';

        (new WarehouseSceneRealtimeObserver)->observe(sceneOutboxMessage(new StockTransferred(
            aggregateId: '0190a0b0-0000-7000-8000-0000000000f2',
            transferRef: 'TR-1',
            originLocationId: '0190a0b0-0000-7000-8000-0000000000a2',
            originNodeId: $origin,
            destinationLocationId: '0190a0b0-0000-7000-8000-0000000000a3',
            destinationNodeId: $destination,
            sku: 'SKU-1',
            lot: null,
            serial: null,
            quantity: 2,
        )));

        Bus::assertDispatched(BroadcastWarehouseSceneUpdated::class, 2);
        Bus::assertDispatched(BroadcastWarehouseSceneUpdated::class, fn (BroadcastWarehouseSceneUpdated $job): bool => $job->nodeId === $origin);
        Bus::assertDispatched(BroadcastWarehouseSceneUpdated::class, fn (BroadcastWarehouseSceneUpdated $job): bool => $job->nodeId === $destination);
    });
});

it('ignora los hechos que no cambian la escena', function (): void {
    withSceneRealtime(function (): void {
        (new WarehouseSceneRealtimeObserver)->observe(sceneOutboxMessage(new LocationActivated(
            aggregateId: '0190a0b0-0000-7000-8000-0000000000f4',
            nodeId: '0190a0b0-0000-7000-8000-0000000000e4',
            code: 'A-01-01-A',
        )));

        Bus::assertNotDispatched(BroadcastWarehouseSceneUpdated::class);
    });
});

it('anti-ráfaga: dos cambios del mismo nodo encolan una sola señal', function (): void {
    withSceneRealtime(function (): void {
        $node = '0190a0b0-0000-7000-8000-0000000000e5';
        $observer = new WarehouseSceneRealtimeObserver;

        $message = sceneOutboxMessage(new ProductLocated(
            aggregateId: '0190a0b0-0000-7000-8000-0000000000f5',
            locationId: '0190a0b0-0000-7000-8000-0000000000a5',
            nodeId: $node,
            sku: 'SKU-1',
            quantity: 5,
        ));

        $observer->observe($message);
        $observer->observe($message);

        Bus::assertDispatched(BroadcastWarehouseSceneUpdated::class, 1);
    });
});

it('no encola nada sin transporte de tiempo real (broadcasting.default inerte)', function (): void {
    config(['broadcasting.default' => 'log']);
    Bus::fake();

    (new WarehouseSceneRealtimeObserver)->observe(sceneOutboxMessage(new ProductLocated(
        aggregateId: '0190a0b0-0000-7000-8000-0000000000f6',
        locationId: '0190a0b0-0000-7000-8000-0000000000a6',
        nodeId: '0190a0b0-0000-7000-8000-0000000000e6',
        sku: 'SKU-1',
        quantity: 5,
    )));

    Bus::assertNotDispatched(BroadcastWarehouseSceneUpdated::class);
});
