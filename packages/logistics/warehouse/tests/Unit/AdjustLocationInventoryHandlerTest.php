<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventory;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventoryHandler;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseHandlerClock(), warehouseHandlerOutbox() y warehouseStockRepo() viven en otros archivos del
// mismo proceso Pest (CreateLocationHandlerTest / LocateProductHandlerTest).

function warehouseExistingStock(int $quantity = 10): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString('0190a0b0-0000-7000-8000-0000000000e1'),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'SKU-1',
        $quantity,
    );
    $stock->releaseEvents();

    return $stock;
}

it('ajusta el inventario existente, guarda, registra el movimiento y publica el evento', function (): void {
    $stockRepo = warehouseStockRepo(warehouseExistingStock(10));
    $outbox = warehouseHandlerOutbox();
    $handler = new AdjustLocationInventoryHandler(
        $stockRepo,
        warehouseCapacityChecker(),
        new RecordDomainEvents($outbox, warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    $handler->handle(new AdjustLocationInventory('0190a0b0-0000-7000-8000-0000000000e1', 'SKU-1', 5, 'cycle count'));

    expect($stockRepo->saves)->toBe(1)
        ->and($stockRepo->movements)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_inventory_adjusted');
});

it('rechaza ajustar un SKU no ubicado en la ubicación', function (): void {
    $handler = new AdjustLocationInventoryHandler(
        warehouseStockRepo(null),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new AdjustLocationInventory('0190a0b0-0000-7000-8000-0000000000e1', 'SKU-1', 5, 'x')))
        ->toThrow(WarehouseException::class);
});

it('rechaza un ajuste que deja la cantidad en negativo', function (): void {
    $handler = new AdjustLocationInventoryHandler(
        warehouseStockRepo(warehouseExistingStock(3)),
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );

    expect(fn () => $handler->handle(new AdjustLocationInventory('0190a0b0-0000-7000-8000-0000000000e1', 'SKU-1', -4, 'pick')))
        ->toThrow(WarehouseException::class);
});
