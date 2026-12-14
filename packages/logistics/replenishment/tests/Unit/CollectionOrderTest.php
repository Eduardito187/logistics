<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Event\CollectionOrderCancelled;
use Logistics\Replenishment\Domain\Event\CollectionOrderCompleted;
use Logistics\Replenishment\Domain\Event\CollectionOrderCreated;
use Logistics\Replenishment\Domain\Event\CollectionOrderDispatched;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderStatus;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;

/**
 * Agregado CollectionOrder (recojo multi-origen): invariantes, dedupe de orígenes, despacho y completado.
 */
function newCollectionOrder(?array $pickups = null): CollectionOrder
{
    return CollectionOrder::create(
        CollectionOrderId::generate(),
        'COL-000001',
        $pickups ?? [PickupPoint::of('node-a'), PickupPoint::of('node-b')],
        'hub-node',
    );
}

it('nace en borrador y emite CollectionOrderCreated', function (): void {
    $order = newCollectionOrder();

    expect($order->status())->toBe(CollectionOrderStatus::Draft)
        ->and($order->vehicleId())->toBeNull()
        ->and($order->date())->toBeNull();

    $events = $order->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(CollectionOrderCreated::class)
        ->and($events[0]->payload())->toMatchArray([
            'reference' => 'COL-000001',
            'consolidation_node_id' => 'hub-node',
        ]);
});

it('rechaza alta con referencia o nodo de consolidación vacío', function (): void {
    expect(fn () => CollectionOrder::create(CollectionOrderId::generate(), ' ', [PickupPoint::of('n')], 'hub'))
        ->toThrow(ReplenishmentException::class)
        ->and(fn () => CollectionOrder::create(CollectionOrderId::generate(), 'COL-1', [PickupPoint::of('n')], ' '))
        ->toThrow(ReplenishmentException::class);
});

it('rechaza alta sin puntos de origen', function (): void {
    expect(fn () => newCollectionOrder([]))
        ->toThrow(ReplenishmentException::class);
});

it('deduplica puntos de recojo repetidos por nodo', function (): void {
    $order = newCollectionOrder([
        PickupPoint::of('node-a', -17.0, -63.0),
        PickupPoint::of('node-a', -16.0, -62.0),
        PickupPoint::of('node-b'),
    ]);

    expect($order->pickups())->toHaveCount(2);
});

it('permite reemplazar puntos en borrador', function (): void {
    $order = newCollectionOrder();
    $order->releaseEvents();

    $order->setPickups([PickupPoint::of('node-x')]);

    expect($order->pickups())->toHaveCount(1);
});

it('despacha una orden en borrador asignando vehículo y fecha, con el contrato PIN exacto', function (): void {
    $order = newCollectionOrder();
    $order->releaseEvents();

    $order->dispatch('vehicle-1', '2026-12-20');

    expect($order->status())->toBe(CollectionOrderStatus::Dispatched)
        ->and($order->vehicleId())->toBe('vehicle-1')
        ->and($order->date())->toBe('2026-12-20');

    $events = $order->releaseEvents();
    expect($events[0])->toBeInstanceOf(CollectionOrderDispatched::class)
        ->and(array_keys($events[0]->payload()))->toBe([
            'collection_order_id', 'reference', 'vehicle_id', 'date', 'pickups', 'consolidation_node_id', 'consolidation_geo',
        ])
        ->and($events[0]->payload()['consolidation_geo'])->toBeNull()
        ->and($events[0]->payload()['vehicle_id'])->toBe('vehicle-1');
});

it('no despacha sin vehículo ni sin fecha', function (): void {
    $order = newCollectionOrder();

    expect(fn () => $order->dispatch(' ', '2026-12-20'))
        ->toThrow(ReplenishmentException::class);

    $other = newCollectionOrder();
    expect(fn () => $other->dispatch('vehicle-1', ' '))
        ->toThrow(ReplenishmentException::class);
});

it('solo despacha una orden en borrador', function (): void {
    $order = newCollectionOrder();
    $order->dispatch('vehicle-1', '2026-12-20');

    expect(fn () => $order->dispatch('vehicle-2', '2026-12-21'))
        ->toThrow(ReplenishmentException::class);
});

it('completa una orden despachada', function (): void {
    $order = newCollectionOrder();
    $order->dispatch('vehicle-1', '2026-12-20');
    $order->releaseEvents();

    $order->markCompleted();

    expect($order->status())->toBe(CollectionOrderStatus::Completed);
    $events = $order->releaseEvents();
    expect($events[0])->toBeInstanceOf(CollectionOrderCompleted::class);
});

it('solo completa una orden despachada', function (): void {
    $order = newCollectionOrder();

    expect(fn () => $order->markCompleted())
        ->toThrow(ReplenishmentException::class);
});

it('anula una orden en borrador o despachada con motivo', function (): void {
    $draft = newCollectionOrder();
    $draft->cancel('Cliente canceló');
    expect($draft->status())->toBe(CollectionOrderStatus::Cancelled);

    $dispatched = newCollectionOrder();
    $dispatched->dispatch('vehicle-1', '2026-12-20');
    $dispatched->releaseEvents();
    $dispatched->cancel('Vehículo averiado');

    expect($dispatched->status())->toBe(CollectionOrderStatus::Cancelled);
    $events = $dispatched->releaseEvents();
    expect($events[0])->toBeInstanceOf(CollectionOrderCancelled::class)
        ->and($events[0]->payload())->toMatchArray(['reason' => 'Vehículo averiado']);
});

it('no anula sin motivo', function (): void {
    $order = newCollectionOrder();

    expect(fn () => $order->cancel(' '))
        ->toThrow(ReplenishmentException::class);
});

it('no anula una orden ya completada', function (): void {
    $order = newCollectionOrder();
    $order->dispatch('vehicle-1', '2026-12-20');
    $order->markCompleted();

    expect(fn () => $order->cancel('Tarde'))
        ->toThrow(ReplenishmentException::class);
});
