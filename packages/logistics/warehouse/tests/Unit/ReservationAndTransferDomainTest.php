<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\PickReservation;
use Logistics\Warehouse\Domain\Model\StockTransfer;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationStatus;
use Logistics\Warehouse\Domain\ValueObject\StockTransferId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

const DOMAIN_LOC = '0190a0b0-0000-7000-8000-00000000d001';
const DOMAIN_DEST = '0190a0b0-0000-7000-8000-00000000d002';
const DOMAIN_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

function domainStockId(): LocationStockId
{
    return LocationStockId::generate();
}

function domainReservation(): PickReservation
{
    return PickReservation::open(
        PickReservationId::generate(),
        DOMAIN_NODE,
        WarehouseLocationId::fromString(DOMAIN_LOC),
        domainStockId(),
        'SKU-1',
        'LOT-A',
        null,
        5,
        'PICK-1',
        'ORD-1',
        new DateTimeImmutable('2026-12-01T12:00:00+00:00'),
        'device-1',
        'device',
        new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
    );
}

it('PickReservation nace activa y graba el hecho de apertura', function (): void {
    $reservation = domainReservation();
    $events = $reservation->releaseEvents();

    expect($reservation->status())->toBe(PickReservationStatus::Active)
        ->and($reservation->isActive())->toBeTrue()
        ->and($reservation->lot())->toBe('LOT-A')
        ->and($events)->toHaveCount(1)
        ->and($events[0]->eventName())->toBe('warehouse.pick_reservation_opened');
});

it('PickReservation se confirma una vez y rechaza confirmar de nuevo', function (): void {
    $reservation = domainReservation();
    $reservation->releaseEvents();

    $reservation->confirm(new DateTimeImmutable('2026-12-01T13:00:00+00:00'));

    expect($reservation->status())->toBe(PickReservationStatus::Confirmed)
        ->and($reservation->resolvedAt())->not->toBeNull();

    expect(fn () => $reservation->release(new DateTimeImmutable('2026-12-01T14:00:00+00:00')))
        ->toThrow(WarehouseException::class);
});

it('PickReservation sabe si venció respecto a un instante', function (): void {
    $reservation = domainReservation(); // expira 2026-12-01T12:00:00Z

    expect($reservation->isExpiredAt(new DateTimeImmutable('2026-12-01T11:59:59+00:00')))->toBeFalse()
        ->and($reservation->isExpiredAt(new DateTimeImmutable('2026-12-01T12:00:01+00:00')))->toBeTrue();
});

it('PickReservation exige referencia y cantidad positiva', function (): void {
    expect(fn () => PickReservation::open(
        PickReservationId::generate(), DOMAIN_NODE, WarehouseLocationId::fromString(DOMAIN_LOC), domainStockId(),
        'SKU-1', null, null, 5, '  ', null, null, null, null, new DateTimeImmutable,
    ))->toThrow(WarehouseException::class);

    expect(fn () => PickReservation::open(
        PickReservationId::generate(), DOMAIN_NODE, WarehouseLocationId::fromString(DOMAIN_LOC), domainStockId(),
        'SKU-1', null, null, 0, 'PICK-X', null, null, null, null, new DateTimeImmutable,
    ))->toThrow(WarehouseException::class);
});

it('StockTransfer graba el hecho y rechaza misma ubicación / cantidad no positiva', function (): void {
    $transfer = StockTransfer::record(
        StockTransferId::generate(),
        'XFER-1',
        WarehouseLocationId::fromString(DOMAIN_LOC),
        DOMAIN_NODE,
        WarehouseLocationId::fromString(DOMAIN_DEST),
        DOMAIN_NODE,
        'SKU-1',
        'LOT-A',
        null,
        3,
        null,
        null,
        new DateTimeImmutable('2026-12-01T12:00:00+00:00'),
    );
    $events = $transfer->releaseEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]->eventName())->toBe('warehouse.stock_transferred');

    expect(fn () => StockTransfer::record(
        StockTransferId::generate(), 'XFER-2',
        WarehouseLocationId::fromString(DOMAIN_LOC), DOMAIN_NODE,
        WarehouseLocationId::fromString(DOMAIN_LOC), DOMAIN_NODE,
        'SKU-1', null, null, 3, null, null, new DateTimeImmutable,
    ))->toThrow(WarehouseException::class);
});

it('LocationStock lleva lote/serie/vencimiento y los expone', function (): void {
    $stock = LocationStock::locate(
        domainStockId(),
        WarehouseLocationId::fromString(DOMAIN_LOC),
        DOMAIN_NODE,
        'SKU-1',
        10,
        'LOT-A',
        'SER-9',
        new DateTimeImmutable('2027-01-15'),
    );

    expect($stock->lot())->toBe('LOT-A')
        ->and($stock->serial())->toBe('SER-9')
        ->and($stock->expiresAt()?->format('Y-m-d'))->toBe('2027-01-15');
});

it('transferOut baja la cantidad y nunca mueve stock reservado', function (): void {
    $stock = LocationStock::locate(domainStockId(), WarehouseLocationId::fromString(DOMAIN_LOC), DOMAIN_NODE, 'SKU-1', 10);
    $stock->reserve(7); // disponible = 3
    $stock->releaseEvents();

    $stock->transferOut(3);
    expect($stock->quantity())->toBe(7)
        ->and($stock->reserved())->toBe(7)
        ->and($stock->available())->toBe(0);

    expect(fn () => $stock->transferOut(1))->toThrow(WarehouseException::class);
});

it('transferIn sube la cantidad', function (): void {
    $stock = LocationStock::locate(domainStockId(), WarehouseLocationId::fromString(DOMAIN_LOC), DOMAIN_NODE, 'SKU-1', 2);
    $stock->releaseEvents();

    $stock->transferIn(5);
    expect($stock->quantity())->toBe(7);
});
