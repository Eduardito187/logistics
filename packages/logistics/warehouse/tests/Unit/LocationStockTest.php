<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Event\LocationInventoryAdjusted;
use Logistics\Warehouse\Domain\Event\ProductLocated;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

function locationStockNew(int $quantity = 10): LocationStock
{
    return LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString('0190a0b0-0000-7000-8000-0000000000e1'),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'SKU-1',
        $quantity,
    );
}

it('ubica un producto con su cantidad inicial y graba ProductLocated', function (): void {
    $stock = locationStockNew(25);

    expect($stock->quantity())->toBe(25)
        ->and($stock->sku())->toBe('SKU-1');

    $events = $stock->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductLocated::class)
        ->and($events[0]->eventName())->toBe('warehouse.product_located');
});

it('permite ubicar con cantidad 0 (reserva de la ubicación al SKU)', function (): void {
    expect(locationStockNew(0)->quantity())->toBe(0);
});

it('rechaza una cantidad inicial negativa', function (): void {
    expect(fn () => locationStockNew(-1))->toThrow(WarehouseException::class);
});

it('rechaza SKU vacío al ubicar', function (): void {
    expect(fn () => LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString('0190a0b0-0000-7000-8000-0000000000e1'),
        '0190a0b0-0000-7000-8000-0000000000aa',
        '   ',
        1,
    ))->toThrow(WarehouseException::class);
});

it('ajusta la cantidad en positivo y en negativo', function (): void {
    $stock = locationStockNew(10);
    $stock->releaseEvents();

    $stock->adjust(5, 'cycle count');
    expect($stock->quantity())->toBe(15);
    $events = $stock->releaseEvents();
    expect($events[0])->toBeInstanceOf(LocationInventoryAdjusted::class)
        ->and($events[0]->quantityAfter)->toBe(15);

    $stock->adjust(-7, 'pick');
    expect($stock->quantity())->toBe(8);
});

it('rechaza un ajuste que deja la cantidad en negativo', function (): void {
    $stock = locationStockNew(3);

    expect(fn () => $stock->adjust(-4, 'pick'))->toThrow(WarehouseException::class);
});

it('rechaza un ajuste de cero', function (): void {
    $stock = locationStockNew(3);

    expect(fn () => $stock->adjust(0, 'noop'))->toThrow(WarehouseException::class);
});

it('rechaza un ajuste sin motivo', function (): void {
    $stock = locationStockNew(3);

    expect(fn () => $stock->adjust(1, '   '))->toThrow(WarehouseException::class);
});
