<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Event\LocationActivated;
use Logistics\Warehouse\Domain\Event\LocationCreated;
use Logistics\Warehouse\Domain\Event\LocationDeactivated;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\LocationStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

function warehouseLocationNew(): WarehouseLocation
{
    return WarehouseLocation::create(
        WarehouseLocationId::generate(),
        '0190a0b0-0000-7000-8000-0000000000aa',
        ' a-01-03-b ',
        LocationPath::of('A', '01', '03', 'B'),
    );
}

it('se crea activa, normaliza el código y graba LocationCreated', function (): void {
    $location = warehouseLocationNew();

    expect($location->isActive())->toBeTrue()
        ->and($location->code())->toBe('A-01-03-B');

    $events = $location->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LocationCreated::class)
        ->and($events[0]->eventName())->toBe('warehouse.location_created');
});

it('rechaza un código vacío', function (): void {
    expect(fn () => WarehouseLocation::create(
        WarehouseLocationId::generate(),
        '0190a0b0-0000-7000-8000-0000000000aa',
        '   ',
        LocationPath::of('A'),
    ))->toThrow(WarehouseException::class);
});

it('rechaza un nodo vacío', function (): void {
    expect(fn () => WarehouseLocation::create(
        WarehouseLocationId::generate(),
        '  ',
        'A-01',
        LocationPath::of('A'),
    ))->toThrow(WarehouseException::class);
});

it('desactiva y reactiva grabando los eventos', function (): void {
    $location = warehouseLocationNew();
    $location->releaseEvents();

    $location->deactivate();
    expect($location->status())->toBe(LocationStatus::Inactive);
    $events = $location->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LocationDeactivated::class);

    $location->activate();
    expect($location->isActive())->toBeTrue();
    $events = $location->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LocationActivated::class);
});

it('rechaza activar una ubicación ya activa', function (): void {
    $location = warehouseLocationNew();

    expect(fn () => $location->activate())->toThrow(WarehouseException::class);
});

it('rechaza desactivar una ubicación ya inactiva', function (): void {
    $location = warehouseLocationNew();
    $location->deactivate();

    expect(fn () => $location->deactivate())->toThrow(WarehouseException::class);
});
