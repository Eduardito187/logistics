<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\WarehouseAnomalyScanner;
use Logistics\Warehouse\Domain\ValueObject\WarehouseAnomaly;

/**
 * Bin de prueba para el escáner de anomalías (AI-002): shape mínimo con overrides por nombre.
 *
 * @return array{location_id: string, code: string, zone: string, aisle: ?string, max_volume_m3: ?float, used_volume_m3: ?float, occupied_qty: int, distinct_skus: int, oldest_stock_at: ?string}
 */
function anomalyBin(
    string $code,
    ?float $maxVolume = 1.0,
    ?float $usedVolume = 0.5,
    int $occupiedQty = 10,
    int $distinctSkus = 1,
    ?string $oldestStockAt = null,
): array {
    return [
        'location_id' => 'loc-'.$code,
        'code' => $code,
        'zone' => 'A',
        'aisle' => '1',
        'max_volume_m3' => $maxVolume,
        'used_volume_m3' => $usedVolume,
        'occupied_qty' => $occupiedQty,
        'distinct_skus' => $distinctSkus,
        'oldest_stock_at' => $oldestStockAt,
    ];
}

it('marca sobre-capacidad cuando el volumen usado supera el máximo', function (): void {
    $scanner = new WarehouseAnomalyScanner;
    $anomalies = $scanner->scan([
        anomalyBin('OVER', maxVolume: 1.0, usedVolume: 1.5),
    ], new DateTimeImmutable);

    expect($anomalies)->toHaveCount(1)
        ->and($anomalies[0]->type)->toBe(WarehouseAnomaly::TYPE_OVER_CAPACITY)
        ->and($anomalies[0]->severity)->toBe('critical')
        ->and($anomalies[0]->reason)->toContain('150%');
});

it('marca conteo inconsistente: hay unidades pero cero SKUs distintos', function (): void {
    $scanner = new WarehouseAnomalyScanner;
    $anomalies = $scanner->scan([
        anomalyBin('MISMATCH', occupiedQty: 7, distinctSkus: 0),
    ], new DateTimeImmutable);

    $types = array_map(static fn (WarehouseAnomaly $a): string => $a->type, $anomalies);
    expect($types)->toContain(WarehouseAnomaly::TYPE_COUNT_MISMATCH);
});

it('marca stock envejecido cuando supera el umbral de días', function (): void {
    $scanner = new WarehouseAnomalyScanner;
    $old = (new DateTimeImmutable)->modify('-400 days')->format(DATE_ATOM);
    $anomalies = $scanner->scan([
        anomalyBin('OLD', oldestStockAt: $old),
    ], new DateTimeImmutable, staleDays: 180);

    $stale = array_values(array_filter($anomalies, static fn (WarehouseAnomaly $a): bool => $a->type === WarehouseAnomaly::TYPE_STALE_STOCK));
    expect($stale)->toHaveCount(1)
        ->and($stale[0]->severity)->toBe('serious'); // 400 > 180*2 → serious
});

it('detecta un outlier alto de ocupación por desviación estándar', function (): void {
    $scanner = new WarehouseAnomalyScanner;
    // Cuatro bins casi vacíos y uno saturado: el saturado es el outlier alto.
    $bins = [
        anomalyBin('B1', usedVolume: 0.1),
        anomalyBin('B2', usedVolume: 0.1),
        anomalyBin('B3', usedVolume: 0.1),
        anomalyBin('B4', usedVolume: 0.1),
        anomalyBin('HIGH', usedVolume: 0.95),
    ];
    $anomalies = $scanner->scan($bins, new DateTimeImmutable, zThreshold: 1.5);

    $high = array_values(array_filter($anomalies, static fn (WarehouseAnomaly $a): bool => $a->type === WarehouseAnomaly::TYPE_OCCUPANCY_OUTLIER_HIGH));
    expect($high)->not->toBeEmpty()
        ->and($high[0]->code)->toBe('HIGH');
});

it('ordena de más grave a menos grave y es determinista', function (): void {
    $scanner = new WarehouseAnomalyScanner;
    $anomalies = $scanner->scan([
        anomalyBin('INFO', occupiedQty: 1, distinctSkus: 1, usedVolume: 0.5),
        anomalyBin('CRIT', maxVolume: 1.0, usedVolume: 2.0),
    ], new DateTimeImmutable);

    // La crítica (sobre-capacidad) va primero.
    expect($anomalies[0]->severity)->toBe('critical')
        ->and($anomalies[0]->code)->toBe('CRIT');
});

it('no rompe con la lista vacía', function (): void {
    $scanner = new WarehouseAnomalyScanner;
    expect($scanner->scan([], new DateTimeImmutable))->toBe([]);
});
