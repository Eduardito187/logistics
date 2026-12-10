<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\StockAgingCalculator;

/**
 * Reconstrucción FIFO de la antigüedad del stock vigente (heatmap del gemelo 3D, frente A2).
 */
it('devuelve la fecha de la entrada más antigua cuando todo el stock sigue vigente', function (): void {
    $oldest = StockAgingCalculator::oldestStockAt([
        ['delta' => 10, 'occurred_at' => '2026-11-01T10:00:00+00:00'],
        ['delta' => 5, 'occurred_at' => '2026-11-20T10:00:00+00:00'],
    ]);

    expect($oldest)->toBe('2026-11-01T10:00:00+00:00');
});

it('consume FIFO: agotado el lote más viejo, la antigüedad pasa al siguiente', function (): void {
    $oldest = StockAgingCalculator::oldestStockAt([
        ['delta' => 10, 'occurred_at' => '2026-11-01T10:00:00+00:00'], // lote viejo
        ['delta' => 5, 'occurred_at' => '2026-11-20T10:00:00+00:00'],  // lote nuevo
        ['delta' => -10, 'occurred_at' => '2026-12-01T10:00:00+00:00'], // consume todo el lote viejo
    ]);

    expect($oldest)->toBe('2026-11-20T10:00:00+00:00');
});

it('devuelve null cuando no queda saldo vigente', function (): void {
    $oldest = StockAgingCalculator::oldestStockAt([
        ['delta' => 8, 'occurred_at' => '2026-11-01T10:00:00+00:00'],
        ['delta' => -8, 'occurred_at' => '2026-11-15T10:00:00+00:00'],
    ]);

    expect($oldest)->toBeNull();
});

it('consume parcialmente el lote más viejo sin cambiar su antigüedad', function (): void {
    $oldest = StockAgingCalculator::oldestStockAt([
        ['delta' => 10, 'occurred_at' => '2026-11-01T10:00:00+00:00'],
        ['delta' => -4, 'occurred_at' => '2026-11-10T10:00:00+00:00'], // quedan 6 del lote viejo
    ]);

    expect($oldest)->toBe('2026-11-01T10:00:00+00:00');
});

it('devuelve null si no hubo entradas', function (): void {
    expect(StockAgingCalculator::oldestStockAt([]))->toBeNull();
});
