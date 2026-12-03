<?php

declare(strict_types=1);

use Logistics\Inventory\Application\Command\PickStock\PickStock;
use Logistics\Inventory\Application\Command\ReceiveStock\ReceiveStock;
use Logistics\Inventory\Application\Command\ReserveStock\ReserveStock;
use Logistics\Inventory\Application\Query\GetLotsForPicking\GetLotsForPicking;
use Logistics\Inventory\Application\Query\GetSkuVelocity\GetSkuVelocity;
use Logistics\Inventory\Application\ReadModel\LotView;
use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Inventory\Infrastructure\Persistence\Eloquent\Model\InventoryLotRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * FEFO (orden de picking por vencimiento) y velocity/ABC (lectura derivada del ledger) contra logistics_test.
 * Skip sin PostgreSQL (el orden "NULLS LAST" y la agregación corren en Postgres).
 */
beforeEach(function (): void {
    $this->commands = app(CommandBus::class);
    $this->queries = app(QueryBus::class);
    $this->warehouse = Uuid::generate()->value;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Recibe un lote por el bus con una fecha de vencimiento opcional.
 */
function fefoReceive(CommandBus $bus, string $warehouse, string $sku, int $qty, ?string $expiresAt, string $receivedAt): void
{
    $bus->dispatch(new ReceiveStock(
        warehouseId: $warehouse,
        sku: $sku,
        quantity: $qty,
        receivedAt: $receivedAt,
        expiresAt: $expiresAt,
    ));
}

it('ordena los lotes de picking por FEFO (vence primero), con los sin vencimiento al final', function (): void {
    // Mismo received_at para que decida el vencimiento: B vence antes que A; C no vence (va al final).
    fefoReceive($this->commands, $this->warehouse, 'FEFO-1', 10, '2027-03-01T00:00:00+00:00', '2026-12-01T10:00:00+00:00');
    fefoReceive($this->commands, $this->warehouse, 'FEFO-1', 5, '2027-01-01T00:00:00+00:00', '2026-12-01T10:00:00+00:00');
    fefoReceive($this->commands, $this->warehouse, 'FEFO-1', 7, null, '2026-12-01T10:00:00+00:00');

    /** @var list<LotView> $lots */
    $lots = $this->queries->ask(new GetLotsForPicking(warehouseId: $this->warehouse, sku: 'FEFO-1'));

    expect($lots)->toHaveCount(3)
        ->and($lots[0]->availableQuantity)->toBe(5)   // vence 2027-01-01
        ->and($lots[1]->availableQuantity)->toBe(10)  // vence 2027-03-01
        ->and($lots[2]->availableQuantity)->toBe(7)   // sin vencimiento (NULLS LAST)
        ->and($lots[2]->expiresAt)->toBeNull();
});

it('ordena los lotes de picking por FIFO (entra primero) cuando se pide esa estrategia', function (): void {
    fefoReceive($this->commands, $this->warehouse, 'FIFO-1', 4, '2027-05-01T00:00:00+00:00', '2026-11-01T10:00:00+00:00');
    fefoReceive($this->commands, $this->warehouse, 'FIFO-1', 8, '2027-01-01T00:00:00+00:00', '2026-11-10T10:00:00+00:00');

    /** @var list<LotView> $lots */
    $lots = $this->queries->ask(new GetLotsForPicking(warehouseId: $this->warehouse, sku: 'FIFO-1', strategy: 'fifo'));

    expect($lots)->toHaveCount(2)
        ->and($lots[0]->availableQuantity)->toBe(4)   // recibido 2026-11-01 (primero)
        ->and($lots[1]->availableQuantity)->toBe(8);  // recibido 2026-11-10 (después)
});

it('excluye del picking los lotes sin disponible', function (): void {
    fefoReceive($this->commands, $this->warehouse, 'FEFO-2', 6, '2027-02-01T00:00:00+00:00', '2026-12-01T10:00:00+00:00');
    /** @var InventoryLotRecord $lot */
    $lot = InventoryLotRecord::query()->where('warehouse_id', $this->warehouse)->where('sku', 'FEFO-2')->firstOrFail();
    $this->commands->dispatch(new ReserveStock(lotId: (string) $lot->getKey(), quantity: 6));
    $this->commands->dispatch(new PickStock(lotId: (string) $lot->getKey(), quantity: 6));

    /** @var list<LotView> $lots */
    $lots = $this->queries->ask(new GetLotsForPicking(warehouseId: $this->warehouse, sku: 'FEFO-2'));

    expect($lots)->toBe([]);
});

/**
 * Recibe, reserva y hace pick de un SKU para generar salida (movimiento 'picked') de la cantidad dada.
 */
function velocityPick(CommandBus $bus, string $warehouse, string $sku, int $received, int $picked): void
{
    $bus->dispatch(new ReceiveStock(warehouseId: $warehouse, sku: $sku, quantity: $received));
    /** @var InventoryLotRecord $lot */
    $lot = InventoryLotRecord::query()->where('warehouse_id', $warehouse)->where('sku', $sku)->firstOrFail();
    $bus->dispatch(new ReserveStock(lotId: (string) $lot->getKey(), quantity: $picked));
    $bus->dispatch(new PickStock(lotId: (string) $lot->getKey(), quantity: $picked));
}

it('deriva la velocidad por SKU y clasifica ABC por Pareto (80/95)', function (): void {
    // Salidas: A=900 (90%), B=80 (8%), C=20 (2%); total 1000.
    velocityPick($this->commands, $this->warehouse, 'VEL-A', 1000, 900);
    velocityPick($this->commands, $this->warehouse, 'VEL-B', 200, 80);
    velocityPick($this->commands, $this->warehouse, 'VEL-C', 100, 20);

    /** @var list<SkuVelocityView> $rows */
    $rows = $this->queries->ask(new GetSkuVelocity(warehouseId: $this->warehouse));

    $byClass = [];
    foreach ($rows as $row) {
        $byClass[$row->sku] = $row->abcClass;
    }

    expect($rows)->toHaveCount(3)
        ->and($rows[0]->sku)->toBe('VEL-A')        // ordenado desc por salida
        ->and($rows[0]->outflowQty)->toBe(900)
        ->and($byClass['VEL-A'])->toBe('A')
        ->and($byClass['VEL-B'])->toBe('B')
        ->and($byClass['VEL-C'])->toBe('C')
        ->and($rows[0]->sharePct)->toBe(90.0);
});
