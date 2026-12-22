<?php

declare(strict_types=1);

use Logistics\FleetOps\Domain\Service\FuelAnomalyScanner;
use Logistics\FleetOps\Domain\ValueObject\FuelAnomaly;

/**
 * Carga de prueba para el escáner de anomalías de combustible (C4): shape mínimo con overrides por nombre.
 * Las fechas llevan offset explícito (+00:00) para que el análisis sea estable en cualquier zona.
 *
 * @return array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}
 */
function fuelRefuel(
    string $id,
    ?int $odometerKm,
    float $liters,
    bool $fullTank,
    string $refueledAt,
): array {
    return [
        'refuel_id' => $id,
        'odometer_km' => $odometerKm,
        'liters' => $liters,
        'full_tank' => $fullTank,
        'refueled_at' => $refueledAt,
    ];
}

/**
 * Serie de un vehículo para el escáner.
 *
 * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>                                                              $refuels
 * @return array{vehicle_id: string, tank_liters: float|null, refuels: list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>}
 */
function fuelSeries(array $refuels, ?float $tankLiters = null, string $vehicleId = 'veh-1'): array
{
    return ['vehicle_id' => $vehicleId, 'tank_liters' => $tankLiters, 'refuels' => $refuels];
}

it('no marca nada en una serie normal y consistente', function (): void {
    $scanner = new FuelAnomalyScanner;
    $series = [fuelSeries([
        fuelRefuel('r1', 1000, 40.0, true, '2026-01-01T08:00:00+00:00'),
        fuelRefuel('r2', 1500, 40.0, true, '2026-01-05T08:00:00+00:00'),
        fuelRefuel('r3', 2000, 40.0, true, '2026-01-10T08:00:00+00:00'),
    ], tankLiters: 60.0)];

    expect($scanner->scan($series))->toBe([]);
});

it('no rompe con la lista vacía', function (): void {
    expect((new FuelAnomalyScanner)->scan([]))->toBe([]);
});

it('marca capacidad de tanque excedida como crítica', function (): void {
    $scanner = new FuelAnomalyScanner;
    $series = [fuelSeries([
        fuelRefuel('r1', 1000, 70.0, true, '2026-01-01T08:00:00+00:00'),
    ], tankLiters: 50.0)];

    $anomalies = $scanner->scan($series);

    expect($anomalies)->toHaveCount(1)
        ->and($anomalies[0]->type)->toBe(FuelAnomaly::TYPE_TANK_CAPACITY_EXCEEDED)
        ->and($anomalies[0]->severity)->toBe('critical')
        ->and($anomalies[0]->refuelId)->toBe('r1')
        ->and($anomalies[0]->reason)->toContain('70.00 L')
        ->and($anomalies[0]->reason)->toContain('50.00 L');
});

it('marca el odómetro que retrocede entre cargas', function (): void {
    $scanner = new FuelAnomalyScanner;
    $series = [fuelSeries([
        fuelRefuel('r1', 2000, 40.0, false, '2026-01-01T08:00:00+00:00'),
        fuelRefuel('r2', 1800, 40.0, false, '2026-01-05T08:00:00+00:00'),
    ])];

    $types = array_map(static fn (FuelAnomaly $a): string => $a->type, $scanner->scan($series));

    expect($types)->toContain(FuelAnomaly::TYPE_ODOMETER_ROLLBACK);
});

it('marca un salto de odómetro absurdo', function (): void {
    $scanner = new FuelAnomalyScanner;
    $series = [fuelSeries([
        fuelRefuel('r1', 1000, 40.0, false, '2026-01-01T08:00:00+00:00'),
        fuelRefuel('r2', 9000, 40.0, false, '2026-01-05T08:00:00+00:00'),
    ])];

    $anomalies = $scanner->scan($series, maxOdometerJumpKm: 2000);
    $jump = array_values(array_filter($anomalies, static fn (FuelAnomaly $a): bool => $a->type === FuelAnomaly::TYPE_ODOMETER_JUMP));

    expect($jump)->toHaveCount(1)
        ->and($jump[0]->refuelId)->toBe('r2');
});

it('marca dos cargas demasiado seguidas (posible fraude)', function (): void {
    $scanner = new FuelAnomalyScanner;
    $series = [fuelSeries([
        fuelRefuel('r1', 1000, 40.0, false, '2026-01-01T08:00:00+00:00'),
        fuelRefuel('r2', 1010, 40.0, false, '2026-01-01T09:00:00+00:00'), // 1 h después
    ])];

    $anomalies = $scanner->scan($series, minGapHours: 2.0);
    $rapid = array_values(array_filter($anomalies, static fn (FuelAnomaly $a): bool => $a->type === FuelAnomaly::TYPE_RAPID_REFUEL));

    expect($rapid)->toHaveCount(1)
        ->and($rapid[0]->refuelId)->toBe('r2');
});

it('detecta un outlier de rendimiento por desviación estándar', function (): void {
    $scanner = new FuelAnomalyScanner;
    // Cuatro tramos a ~12.5 km/l y uno disparado a 50 km/l (lectura/consumo imposible): el último es outlier.
    $series = [fuelSeries([
        fuelRefuel('r0', 0, 40.0, true, '2026-01-01T08:00:00+00:00'),
        fuelRefuel('r1', 500, 40.0, true, '2026-01-02T08:00:00+00:00'),
        fuelRefuel('r2', 1000, 40.0, true, '2026-01-03T08:00:00+00:00'),
        fuelRefuel('r3', 1500, 40.0, true, '2026-01-04T08:00:00+00:00'),
        fuelRefuel('r4', 2000, 40.0, true, '2026-01-05T08:00:00+00:00'),
        fuelRefuel('r5', 2500, 10.0, true, '2026-01-06T08:00:00+00:00'), // 500 km / 10 L = 50 km/l
    ], tankLiters: 60.0)];

    $anomalies = $scanner->scan($series, zThreshold: 2.0);
    $eff = array_values(array_filter($anomalies, static fn (FuelAnomaly $a): bool => $a->type === FuelAnomaly::TYPE_EFFICIENCY_OUTLIER));

    expect($eff)->toHaveCount(1)
        ->and($eff[0]->refuelId)->toBe('r5')
        ->and($eff[0]->reason)->toContain('km/L');
});

it('ordena de más grave a menos grave y es determinista', function (): void {
    $scanner = new FuelAnomalyScanner;
    $series = [
        fuelSeries([
            fuelRefuel('crit', 1000, 70.0, true, '2026-01-02T08:00:00+00:00'),
        ], tankLiters: 50.0, vehicleId: 'veh-crit'),
        fuelSeries([
            fuelRefuel('w1', 1000, 40.0, false, '2026-01-01T08:00:00+00:00'),
            fuelRefuel('w2', 1010, 40.0, false, '2026-01-01T08:30:00+00:00'), // rapid refuel (warning)
        ], vehicleId: 'veh-warn'),
    ];

    $anomalies = $scanner->scan($series);
    $last = $anomalies[count($anomalies) - 1];

    // La crítica (capacidad) va primero, el warning (rapid refuel) después.
    expect($anomalies[0]->severity)->toBe('critical')
        ->and($anomalies[0]->type)->toBe(FuelAnomaly::TYPE_TANK_CAPACITY_EXCEEDED)
        ->and($last->type)->toBe(FuelAnomaly::TYPE_RAPID_REFUEL);
});
