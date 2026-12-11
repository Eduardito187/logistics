<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\WarehouseTourNarrator;
use Logistics\Warehouse\Domain\ValueObject\AisleCongestionEstimate;
use Logistics\Warehouse\Domain\ValueObject\NarrationStop;
use Logistics\Warehouse\Domain\ValueObject\WarehouseAnomaly;

it('arma un recorrido ordenado: panorámica, anomalías, congestión y cierre', function (): void {
    $narrator = new WarehouseTourNarrator;
    $stops = $narrator->narrate(
        ['bins_total' => 100, 'bins_placed' => 90, 'avg_occupancy_pct' => 42, 'anomaly_count' => 2],
        [
            new WarehouseAnomaly('loc-A1', 'A-1', 'A', '1', WarehouseAnomaly::TYPE_OVER_CAPACITY, 'critical', 'Over capacity.'),
            new WarehouseAnomaly('loc-B2', 'B-2', 'B', '2', WarehouseAnomaly::TYPE_STALE_STOCK, 'serious', 'Stale stock.'),
        ],
        [new AisleCongestionEstimate('3', 'midday_peak', 48.0, 4, 1.5, AisleCongestionEstimate::LEVEL_CRITICAL)],
    );

    // overview + 2 anomalías + congestión + cierre = 5 paradas, en orden 0..4.
    expect($stops)->toHaveCount(5)
        ->and($stops[0])->toBeInstanceOf(NarrationStop::class)
        ->and($stops[0]->titleKey)->toBe('warehouse.ai.narration.overview.title')
        ->and($stops[0]->order)->toBe(0)
        ->and($stops[1]->titleKey)->toBe('warehouse.ai.narration.anomaly.title')
        ->and($stops[1]->locationIds)->toBe(['loc-A1'])
        ->and($stops[1]->focusKey)->toBe('A-1')
        ->and($stops[3]->titleKey)->toBe('warehouse.ai.narration.congestion.title')
        ->and($stops[3]->focusKey)->toBe('3')
        ->and($stops[4]->titleKey)->toBe('warehouse.ai.narration.closing.title')
        ->and($stops[4]->order)->toBe(4);
});

it('usa el bullet "sin anomalías" cuando no hay ninguna y omite la parada de congestión', function (): void {
    $narrator = new WarehouseTourNarrator;
    $stops = $narrator->narrate(
        ['bins_total' => 10, 'bins_placed' => 10, 'avg_occupancy_pct' => 0, 'anomaly_count' => 0],
        [],
        [],
    );

    // Solo panorámica + cierre.
    expect($stops)->toHaveCount(2)
        ->and($stops[0]->bullets[2]['key'])->toBe('warehouse.ai.narration.overview.anomalies_none')
        ->and($stops[1]->titleKey)->toBe('warehouse.ai.narration.closing.title');
});

it('limita las paradas de anomalías al tope', function (): void {
    $narrator = new WarehouseTourNarrator;
    $many = [];
    foreach (range(1, 6) as $i) {
        $many[] = new WarehouseAnomaly("loc-{$i}", "C-{$i}", 'A', '1', WarehouseAnomaly::TYPE_COUNT_MISMATCH, 'serious', 'Mismatch.');
    }
    $stops = $narrator->narrate(
        ['bins_total' => 50, 'bins_placed' => 50, 'avg_occupancy_pct' => 30, 'anomaly_count' => 6],
        $many,
        [],
    );

    // overview + 3 anomalías (tope) + cierre = 5.
    expect($stops)->toHaveCount(5);
});
