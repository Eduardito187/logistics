<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPickHandler;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservation;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservationHandler;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePick;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePickHandler;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseStockRepo(), warehouseHandlerOutbox() y warehouseHandlerClock() viven en otros archivos del
// mismo proceso Pest (CreateLocationHandlerTest / LocateProductHandlerTest).

const PICK_LOC_ID = '0190a0b0-0000-7000-8000-0000000000e1';

function pickStock(int $quantity = 10, int $reserve = 0): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString(PICK_LOC_ID),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'SKU-1',
        $quantity,
    );
    if ($reserve > 0) {
        $stock->reserve($reserve);
    }
    $stock->releaseEvents();

    return $stock;
}

it('ReservePick reserva, guarda y publica el evento (sin asentar movimiento)', function (): void {
    $repo = warehouseStockRepo(pickStock(10));
    $outbox = warehouseHandlerOutbox();
    $handler = new ReservePickHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new ReservePick(PICK_LOC_ID, 'SKU-1', 4));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toBe(0)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reserved');
});

it('ReservePick rechaza un SKU no ubicado', function (): void {
    $handler = new ReservePickHandler(
        warehouseStockRepo(null),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
    );

    expect(fn () => $handler->handle(new ReservePick(PICK_LOC_ID, 'SKU-1', 1)))
        ->toThrow(WarehouseException::class);
});

it('ConfirmPick confirma, asienta el movimiento negativo y publica el evento', function (): void {
    $repo = warehouseStockRepo(pickStock(10, 4));
    $outbox = warehouseHandlerOutbox();
    $handler = new ConfirmPickHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()), warehouseHandlerClock());

    $handler->handle(new ConfirmPick(PICK_LOC_ID, 'SKU-1', 4));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_confirmed');
});

it('ConfirmPick rechaza confirmar más de lo reservado', function (): void {
    $handler = new ConfirmPickHandler(
        warehouseStockRepo(pickStock(10, 2)),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new ConfirmPick(PICK_LOC_ID, 'SKU-1', 3)))
        ->toThrow(WarehouseException::class);
});

it('ReleasePickReservation libera, guarda y publica el evento (sin movimiento)', function (): void {
    $repo = warehouseStockRepo(pickStock(10, 4));
    $outbox = warehouseHandlerOutbox();
    $handler = new ReleasePickReservationHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new ReleasePickReservation(PICK_LOC_ID, 'SKU-1', 4));

    expect($repo->saves)->toBe(1)
        ->and($repo->movements)->toBe(0)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.pick_reservation_released');
});
