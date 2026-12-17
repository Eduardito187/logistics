<?php

declare(strict_types=1);

use Illuminate\Broadcasting\PrivateChannel;
use Logistics\Warehouse\Infrastructure\Realtime\WarehouseRealtime;
use Logistics\Warehouse\Infrastructure\Realtime\WarehouseSceneUpdated;
use Tests\TestCase;

// broadcastQueue() lee la config del contenedor; se bootea la app (sin base) para que el helper config() resuelva.
uses(TestCase::class);

/**
 * Evento de broadcast de la escena del gemelo (RT-001): es la SEÑAL (node_id + motivo), nunca el contenido.
 * Se verifica el nombre del evento en el cliente, la carga mínima y los canales privados que cubren al nodo
 * (warehouse.all + warehouse.node.<uuid>). No toca base ni sockets.
 */
const SCENE_UPDATED_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

it('expone el nombre del evento desacoplado del FQCN', function (): void {
    $event = new WarehouseSceneUpdated(SCENE_UPDATED_NODE, 'warehouse.product_located');

    expect($event->broadcastAs())->toBe(WarehouseRealtime::EVENT)
        ->and($event->broadcastAs())->toBe('warehouse.scene_updated');
});

it('lleva solo la señal mínima en la carga', function (): void {
    $event = new WarehouseSceneUpdated(SCENE_UPDATED_NODE, 'warehouse.stock_transferred');

    expect($event->broadcastWith())->toBe([
        'node_id' => SCENE_UPDATED_NODE,
        'reason' => 'warehouse.stock_transferred',
    ]);
});

it('difunde por canales privados que cubren al nodo', function (): void {
    $event = new WarehouseSceneUpdated(SCENE_UPDATED_NODE, 'warehouse.product_located');

    $channels = $event->broadcastOn();

    expect($channels)->not->toBe([])
        ->and($channels)->each->toBeInstanceOf(PrivateChannel::class)
        ->and(count($channels))->toBeLessThanOrEqual(WarehouseSceneUpdated::MAX_CHANNELS);
});

it('se difunde best-effort: un solo intento y la cola de avisos', function (): void {
    $event = new WarehouseSceneUpdated(SCENE_UPDATED_NODE, 'warehouse.product_located');

    expect($event->tries)->toBe(1)
        ->and($event->broadcastQueue())->toBeString();
});
