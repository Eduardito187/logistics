<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Event\SupplyOrderApproved;
use Logistics\Replenishment\Domain\Event\SupplyOrderCancelled;
use Logistics\Replenishment\Domain\Event\SupplyOrderCreated;
use Logistics\Replenishment\Domain\Event\SupplyOrderInTransit;
use Logistics\Replenishment\Domain\Event\SupplyOrderReceived;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderStatus;

/**
 * Agregado SupplyOrder: invariantes de alta, transiciones de estado y eventos de dominio emitidos.
 */
function newSupplyOrder(?array $lines = null): SupplyOrder
{
    return SupplyOrder::create(
        SupplyOrderId::generate(),
        'REP-000001',
        'origin-node',
        'destination-node',
        $lines ?? [SupplyLine::of('DIS-1', 10)],
    );
}

it('nace en borrador y emite SupplyOrderCreated con su contrato', function (): void {
    $order = newSupplyOrder();

    expect($order->status())->toBe(SupplyOrderStatus::Draft);

    $events = $order->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(SupplyOrderCreated::class)
        ->and($events[0]->payload())->toMatchArray([
            'reference' => 'REP-000001',
            'origin_node_id' => 'origin-node',
            'destination_node_id' => 'destination-node',
            'lines' => [['sku' => 'DIS-1', 'quantity' => 10]],
        ]);
});

it('rechaza alta con referencia vacía', function (): void {
    expect(fn () => SupplyOrder::create(SupplyOrderId::generate(), '  ', 'a', 'b', [SupplyLine::of('X', 1)]))
        ->toThrow(ReplenishmentException::class);
});

it('rechaza alta con origen o destino vacío', function (): void {
    expect(fn () => SupplyOrder::create(SupplyOrderId::generate(), 'REP-1', ' ', 'b', [SupplyLine::of('X', 1)]))
        ->toThrow(ReplenishmentException::class)
        ->and(fn () => SupplyOrder::create(SupplyOrderId::generate(), 'REP-1', 'a', ' ', [SupplyLine::of('X', 1)]))
        ->toThrow(ReplenishmentException::class);
});

it('rechaza alta con origen igual al destino', function (): void {
    expect(fn () => SupplyOrder::create(SupplyOrderId::generate(), 'REP-1', 'same', 'same', [SupplyLine::of('X', 1)]))
        ->toThrow(ReplenishmentException::class);
});

it('rechaza alta sin líneas', function (): void {
    expect(fn () => newSupplyOrder([]))
        ->toThrow(ReplenishmentException::class);
});

it('rechaza alta con SKU repetido en las líneas', function (): void {
    expect(fn () => newSupplyOrder([SupplyLine::of('DIS-1', 1), SupplyLine::of('dis-1', 2)]))
        ->toThrow(ReplenishmentException::class);
});

it('permite reemplazar líneas en borrador', function (): void {
    $order = newSupplyOrder();
    $order->releaseEvents();

    $order->setLines([SupplyLine::of('DIS-2', 3), SupplyLine::of('DIS-3', 4)]);

    expect($order->lines())->toHaveCount(2);
});

it('no permite editar líneas fuera de borrador', function (): void {
    $order = newSupplyOrder();
    $order->approve();

    expect(fn () => $order->setLines([SupplyLine::of('DIS-9', 1)]))
        ->toThrow(ReplenishmentException::class);
});

it('aprueba una orden en borrador y emite el evento PIN con el contrato exacto', function (): void {
    $order = newSupplyOrder();
    $order->releaseEvents();

    $order->approve();

    expect($order->status())->toBe(SupplyOrderStatus::Approved);
    $events = $order->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(SupplyOrderApproved::class)
        ->and($events[0]->payload())->toMatchArray([
            'reference' => 'REP-000001',
            'origin_node_id' => 'origin-node',
            'destination_node_id' => 'destination-node',
            'lines' => [['sku' => 'DIS-1', 'quantity' => 10]],
        ])
        ->and(array_keys($events[0]->payload()))->toBe([
            'supply_order_id', 'reference', 'origin_node_id', 'destination_node_id', 'lines',
        ]);
});

it('solo aprueba una orden en borrador', function (): void {
    $order = newSupplyOrder();
    $order->approve();

    expect(fn () => $order->approve())
        ->toThrow(ReplenishmentException::class);
});

it('recorre el camino feliz draft → approved → in_transit → received', function (): void {
    $order = newSupplyOrder();
    $order->approve();
    $order->markInTransit();
    expect($order->status())->toBe(SupplyOrderStatus::InTransit);

    $order->releaseEvents();
    $order->markReceived();

    expect($order->status())->toBe(SupplyOrderStatus::Received);
    $events = $order->releaseEvents();
    expect($events[0])->toBeInstanceOf(SupplyOrderReceived::class);
});

it('solo pone en tránsito una orden aprobada', function (): void {
    $order = newSupplyOrder();

    expect(fn () => $order->markInTransit())
        ->toThrow(ReplenishmentException::class);
});

it('solo recibe una orden en tránsito', function (): void {
    $order = newSupplyOrder();
    $order->approve();

    expect(fn () => $order->markReceived())
        ->toThrow(ReplenishmentException::class);
});

it('emite SupplyOrderInTransit al ponerla en tránsito', function (): void {
    $order = newSupplyOrder();
    $order->approve();
    $order->releaseEvents();

    $order->markInTransit();

    $events = $order->releaseEvents();
    expect($events[0])->toBeInstanceOf(SupplyOrderInTransit::class);
});

it('anula una orden en borrador con motivo', function (): void {
    $order = newSupplyOrder();
    $order->releaseEvents();

    $order->cancel('Sin stock en origen');

    expect($order->status())->toBe(SupplyOrderStatus::Cancelled);
    $events = $order->releaseEvents();
    expect($events[0])->toBeInstanceOf(SupplyOrderCancelled::class)
        ->and($events[0]->payload())->toMatchArray(['reason' => 'Sin stock en origen']);
});

it('anula una orden aprobada', function (): void {
    $order = newSupplyOrder();
    $order->approve();

    $order->cancel('Cambio de plan');

    expect($order->status())->toBe(SupplyOrderStatus::Cancelled);
});

it('no anula una orden sin motivo', function (): void {
    $order = newSupplyOrder();

    expect(fn () => $order->cancel('  '))
        ->toThrow(ReplenishmentException::class);
});

it('no anula una orden ya en tránsito', function (): void {
    $order = newSupplyOrder();
    $order->approve();
    $order->markInTransit();

    expect(fn () => $order->cancel('Tarde'))
        ->toThrow(ReplenishmentException::class);
});
