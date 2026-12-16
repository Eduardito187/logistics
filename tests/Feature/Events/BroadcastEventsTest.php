<?php

declare(strict_types=1);

use App\Events\DashboardUpdated;
use App\Events\PickingUpdated;
use App\Events\StoreUpdated;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Eventos de broadcast del cockpit (operations/picking/store): nombre estable, canales privados y carga
 * primitiva. broadcastQueue sale de la config de colas.
 */
it('DashboardUpdated difunde dashboard.updated con la fecha del plan', function (): void {
    $e = new DashboardUpdated(['operations.all', 'operations.city.santa_cruz'], '2026-12-16');

    expect($e->broadcastAs())->toBe('dashboard.updated')
        ->and($e->broadcastWith())->toBe(['plan_date' => '2026-12-16'])
        ->and($e->broadcastOn())->toHaveCount(2)
        ->and($e->broadcastOn()[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($e->broadcastQueue())->toBeString()->not->toBe('');
});

it('PickingUpdated difunde picking.updated con las pistas del envío', function (): void {
    $e = new PickingUpdated(['picking.all'], 'ship-1', 'ORD-1', 'plan-1', 'veh-1');

    expect($e->broadcastAs())->toBe('picking.updated')
        ->and($e->broadcastWith())->toBe([
            'shipment_id' => 'ship-1',
            'order_reference' => 'ORD-1',
            'plan_id' => 'plan-1',
            'vehicle_id' => 'veh-1',
        ])
        ->and($e->broadcastOn())->toHaveCount(1)
        ->and($e->broadcastQueue())->toBeString();
});

it('StoreUpdated difunde store.updated con el nodo y el envío', function (): void {
    $e = new StoreUpdated(['store.all', 'store.node.abc'], 'node-1', null);

    expect($e->broadcastAs())->toBe('store.updated')
        ->and($e->broadcastWith())->toBe(['node_id' => 'node-1', 'shipment_id' => null])
        ->and($e->broadcastOn())->toHaveCount(2)
        ->and($e->broadcastQueue())->toBeString();
});
