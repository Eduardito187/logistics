<?php

declare(strict_types=1);

use Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse\ListLogicalOnHandByWarehouse;
use Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse\ListLogicalOnHandByWarehouseHandler;
use Logistics\Inventory\Application\ReadModel\LogicalOnHandView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;

/**
 * Shape de la lectura de on-hand lógico por almacén (OLA II). El handler solo envuelve en ReadModels las
 * filas que agrega el read store en SQL; aquí se verifica el contrato con un read store falso en memoria.
 */

/**
 * StockQueryStore falso: solo implementa logicalOnHandByWarehouse (devuelve filas prefijadas); el resto del
 * contrato no se ejercita en este test de shape.
 *
 * @param list<array{sku: string, on_hand: int, reserved: int, available: int}> $rows
 */
function fakeLogicalStore(array $rows): StockQueryStore
{
    return new class($rows) implements StockQueryStore
    {
        /** @param list<array{sku: string, on_hand: int, reserved: int, available: int}> $rows */
        public function __construct(private array $rows) {}

        public function logicalOnHandByWarehouse(string $warehouseId, int $limit = 1000, ?string $afterSku = null): array
        {
            return $this->rows;
        }

        public function onHandByOwner(string $warehouseId, string $sku, ?string $ownerPartyId = null, ?string $fulfillmentMode = null): array
        {
            return [];
        }

        public function lots(?string $warehouseId = null, ?string $sku = null, ?string $ownerPartyId = null, ?string $fulfillmentMode = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function countLots(?string $warehouseId = null, ?string $sku = null, ?string $ownerPartyId = null, ?string $fulfillmentMode = null): int
        {
            return 0;
        }

        public function availableToPromise(string $warehouseId, string $sku, ?string $ownerPartyId = null): int
        {
            return 0;
        }

        public function lotsForPicking(string $warehouseId, string $sku, string $strategy = 'fefo', ?string $ownerPartyId = null, int $limit = 100): array
        {
            return [];
        }

        public function velocity(?string $warehouseId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 500): array
        {
            return [];
        }

        public function dailyOutflow(string $sku, ?string $warehouseId, DateTimeImmutable $from, DateTimeImmutable $to): array
        {
            return [];
        }

        public function inventorySummary(?string $warehouseId = null): array
        {
            return ['skus' => 0, 'on_hand' => 0, 'reserved' => 0, 'available' => 0, 'value_cents' => 0, 'currency' => 'BOB'];
        }
    };
}

it('envuelve en LogicalOnHandView cada fila agregada por sku', function (): void {
    $handler = new ListLogicalOnHandByWarehouseHandler(fakeLogicalStore([
        ['sku' => 'DIS-1', 'on_hand' => 12, 'reserved' => 2, 'available' => 10],
        ['sku' => 'DIS-2', 'on_hand' => 5, 'reserved' => 0, 'available' => 5],
    ]));

    $views = $handler->handle(new ListLogicalOnHandByWarehouse(warehouseId: 'wh-central'));

    expect($views)->toHaveCount(2)
        ->and($views[0])->toBeInstanceOf(LogicalOnHandView::class);

    expect($views[0]->toArray())->toBe([
        'sku' => 'DIS-1',
        'on_hand' => 12,
        'reserved' => 2,
        'available' => 10,
    ]);
    expect($views[1]->sku)->toBe('DIS-2')
        ->and($views[1]->onHand)->toBe(5)
        ->and($views[1]->available)->toBe(5);
});

it('devuelve lista vacía cuando el almacén no tiene stock', function (): void {
    $handler = new ListLogicalOnHandByWarehouseHandler(fakeLogicalStore([]));

    expect($handler->handle(new ListLogicalOnHandByWarehouse(warehouseId: 'wh-vacio')))->toBe([]);
});

it('reenvía al read store el cursor keyset (afterSku) y el tamaño de página', function (): void {
    // Store espía: captura los argumentos con que el handler invoca la paginación por keyset.
    $spy = new class implements StockQueryStore
    {
        public ?string $seenAfterSku = null;

        public int $seenLimit = 0;

        public function logicalOnHandByWarehouse(string $warehouseId, int $limit = 1000, ?string $afterSku = null): array
        {
            $this->seenLimit = $limit;
            $this->seenAfterSku = $afterSku;

            return [];
        }

        public function onHandByOwner(string $warehouseId, string $sku, ?string $ownerPartyId = null, ?string $fulfillmentMode = null): array
        {
            return [];
        }

        public function lots(?string $warehouseId = null, ?string $sku = null, ?string $ownerPartyId = null, ?string $fulfillmentMode = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function countLots(?string $warehouseId = null, ?string $sku = null, ?string $ownerPartyId = null, ?string $fulfillmentMode = null): int
        {
            return 0;
        }

        public function availableToPromise(string $warehouseId, string $sku, ?string $ownerPartyId = null): int
        {
            return 0;
        }

        public function lotsForPicking(string $warehouseId, string $sku, string $strategy = 'fefo', ?string $ownerPartyId = null, int $limit = 100): array
        {
            return [];
        }

        public function velocity(?string $warehouseId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 500): array
        {
            return [];
        }

        public function dailyOutflow(string $sku, ?string $warehouseId, DateTimeImmutable $from, DateTimeImmutable $to): array
        {
            return [];
        }

        public function inventorySummary(?string $warehouseId = null): array
        {
            return ['skus' => 0, 'on_hand' => 0, 'reserved' => 0, 'available' => 0, 'value_cents' => 0, 'currency' => 'BOB'];
        }
    };

    (new ListLogicalOnHandByWarehouseHandler($spy))->handle(
        new ListLogicalOnHandByWarehouse(warehouseId: 'wh-central', limit: 250, afterSku: 'DIS-9'),
    );

    expect($spy->seenLimit)->toBe(250)
        ->and($spy->seenAfterSku)->toBe('DIS-9');
});
