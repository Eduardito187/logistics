<?php

declare(strict_types=1);

use Logistics\Inventory\Application\Query\GetInventorySummary\GetInventorySummary;
use Logistics\Inventory\Application\ReadModel\InventorySummaryView;
use Logistics\Inventory\Infrastructure\Persistence\Eloquent\Model\InventoryLotRecord;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Resumen agregado del inventario (tiles de cabecera). Verifica que el read store agregue en SQL las sumas
 * correctas (SKUs distintos, on-hand, reservado, disponible y valor en centavos) con y sin filtro de
 * almacén. Corre contra logistics_test; skip sin PostgreSQL (la agregación usa SQL real).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
});

it('agrega SKUs, on-hand, reservado, disponible y valor acotado a un almacén', function (): void {
    $warehouse = Uuid::generate()->value;
    $other = Uuid::generate()->value;

    InventoryLotRecord::factory()->create([
        'warehouse_id' => $warehouse,
        'sku' => 'SUM-S1',
        'available_quantity' => 10,
        'reserved_quantity' => 5,
        'unit_cost_cents' => 100,
        'currency' => 'BOB',
    ]);
    InventoryLotRecord::factory()->create([
        'warehouse_id' => $warehouse,
        'sku' => 'SUM-S2',
        'available_quantity' => 20,
        'reserved_quantity' => 0,
        'unit_cost_cents' => 200,
        'currency' => 'BOB',
    ]);
    // Lote en OTRO almacén: no debe contar en el resumen filtrado.
    InventoryLotRecord::factory()->create([
        'warehouse_id' => $other,
        'sku' => 'SUM-S3',
        'available_quantity' => 3,
        'reserved_quantity' => 0,
        'unit_cost_cents' => 1000,
        'currency' => 'BOB',
    ]);

    /** @var InventorySummaryView $summary */
    $summary = app(QueryBus::class)->ask(new GetInventorySummary(warehouseId: $warehouse));

    expect($summary)->toBeInstanceOf(InventorySummaryView::class);
    expect($summary->toArray())->toBe([
        'skus' => 2,
        'on_hand' => 35,          // (10+5) + (20+0)
        'reserved' => 5,
        'available' => 30,        // 10 + 20
        'value_cents' => 5500,    // 15*100 + 20*200
        'currency' => 'BOB',
    ]);
});

it('sin filtro de almacén suma todos los lotes', function (): void {
    $warehouse = Uuid::generate()->value;

    InventoryLotRecord::factory()->create([
        'warehouse_id' => $warehouse,
        'sku' => 'ALL-S1',
        'available_quantity' => 4,
        'reserved_quantity' => 1,
        'unit_cost_cents' => 50,
        'currency' => 'BOB',
    ]);

    /** @var InventorySummaryView $summary */
    $summary = app(QueryBus::class)->ask(new GetInventorySummary);

    expect($summary->skus)->toBeGreaterThanOrEqual(1)
        ->and($summary->onHand)->toBeGreaterThanOrEqual(5)
        ->and($summary->currency)->toBe('BOB');
});

it('devuelve ceros y moneda por defecto cuando el almacén no tiene stock', function (): void {
    $empty = Uuid::generate()->value;

    /** @var InventorySummaryView $summary */
    $summary = app(QueryBus::class)->ask(new GetInventorySummary(warehouseId: $empty));

    expect($summary->toArray())->toBe([
        'skus' => 0,
        'on_hand' => 0,
        'reserved' => 0,
        'available' => 0,
        'value_cents' => 0,
        'currency' => 'BOB',
    ]);
});
