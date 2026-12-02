<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Event\PickConfirmed;
use Logistics\Warehouse\Domain\Event\PickReservationReleased;
use Logistics\Warehouse\Domain\Event\PickReserved;
use Logistics\Warehouse\Domain\Exception\WarehouseException;

// locationStockNew() vive en LocationStockTest (mismo proceso Pest).

it('reserva compromete lo disponible sin tocar la cantidad vigente', function (): void {
    $stock = locationStockNew(10);
    $stock->releaseEvents();

    $stock->reserve(4);

    expect($stock->quantity())->toBe(10)
        ->and($stock->reserved())->toBe(4)
        ->and($stock->available())->toBe(6);

    $events = $stock->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PickReserved::class)
        ->and($events[0]->eventName())->toBe('warehouse.pick_reserved')
        ->and($events[0]->availableAfter)->toBe(6);
});

it('rechaza reservar por encima de lo disponible', function (): void {
    $stock = locationStockNew(5);
    $stock->reserve(3);

    expect(fn () => $stock->reserve(3))->toThrow(WarehouseException::class);
});

it('rechaza reservar una cantidad no positiva', function (): void {
    $stock = locationStockNew(5);

    expect(fn () => $stock->reserve(0))->toThrow(WarehouseException::class);
});

it('confirmar un pick baja la reserva y la cantidad vigente', function (): void {
    $stock = locationStockNew(10);
    $stock->reserve(4);
    $stock->releaseEvents();

    $stock->confirmPick(4);

    expect($stock->quantity())->toBe(6)
        ->and($stock->reserved())->toBe(0)
        ->and($stock->available())->toBe(6);

    $events = $stock->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PickConfirmed::class)
        ->and($events[0]->quantityAfter)->toBe(6)
        ->and($events[0]->reservedAfter)->toBe(0);
});

it('rechaza confirmar más de lo reservado', function (): void {
    $stock = locationStockNew(10);
    $stock->reserve(2);

    expect(fn () => $stock->confirmPick(3))->toThrow(WarehouseException::class);
});

it('liberar una reserva devuelve disponibilidad sin tocar la cantidad vigente', function (): void {
    $stock = locationStockNew(10);
    $stock->reserve(4);
    $stock->releaseEvents();

    $stock->releaseReservation(4);

    expect($stock->quantity())->toBe(10)
        ->and($stock->reserved())->toBe(0)
        ->and($stock->available())->toBe(10);

    $events = $stock->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PickReservationReleased::class)
        ->and($events[0]->availableAfter)->toBe(10);
});

it('rechaza liberar más de lo reservado', function (): void {
    $stock = locationStockNew(10);
    $stock->reserve(2);

    expect(fn () => $stock->releaseReservation(3))->toThrow(WarehouseException::class);
});

it('reserva, confirma parcial y mantiene el resto reservado', function (): void {
    $stock = locationStockNew(10);
    $stock->reserve(6);
    $stock->confirmPick(4);

    expect($stock->quantity())->toBe(6)
        ->and($stock->reserved())->toBe(2)
        ->and($stock->available())->toBe(4);
});
