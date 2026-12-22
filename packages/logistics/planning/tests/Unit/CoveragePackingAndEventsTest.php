<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Event\DailyPlanGenerated;
use Logistics\Planning\Domain\Event\DailyPlanRequested;
use Logistics\Planning\Domain\Event\StopRemovedFromPlan;
use Logistics\Planning\Domain\Packing\ExtremePoint;
use Logistics\Planning\Domain\Packing\Pallet;
use Logistics\Planning\Domain\Packing\StowageMetrics;
use Logistics\Planning\Domain\Packing\VehicleClass;
use Logistics\Planning\Domain\ValueObject\PackedBox;
use Logistics\Planning\Domain\ValueObject\PublishDecision;
use Logistics\Planning\Domain\ValueObject\TruckLoadPlan;
use Logistics\Planning\Domain\ValueObject\UnfitBox;

/**
 * Cobertura de la geometría de estiba (Extreme-Point / pallets / métricas / catálogo de vehículos), los
 * value objects de carga y publicación, y los eventos del auto-planificador del contexto planning. Todo
 * PHP puro, sin base de datos; medidas en centímetros como el resto del dominio de estiba.
 */

// --- ExtremePoint ---

it('da una clave estable al punto extremo redondeando a 0,1 mm', function (): void {
    $point = new ExtremePoint(10.123, 20.456, 30.0);

    expect($point->x)->toBe(10.123)
        ->and($point->key())->toBe('10.12|20.46|30');
});

// --- Pallet ---

it('resume una tarima de la estiba a primitivos', function (): void {
    $boxes = [
        new PackedBox(0.0, 0.0, 0.0, 40.0, 30.0, 20.0, 'SKU-1', 'Caja 1', false, 1, 5.0),
        new PackedBox(0.0, 0.0, 20.0, 40.0, 30.0, 20.0, 'SKU-1', 'Caja 2', false, 2, 5.0),
    ];
    $pallet = new Pallet(1, 0.0, 0.0, 120.0, 100.0, 40.0, 10.0, false, $boxes);

    expect($pallet->boxCount())->toBe(2)
        ->and($pallet->toArray())->toBe([
            'index' => 1,
            'x' => 0.0,
            'y' => 0.0,
            'footprint_l_cm' => 120.0,
            'footprint_w_cm' => 100.0,
            'stack_h_cm' => 40.0,
            'weight_kg' => 10.0,
            'over_height' => false,
            'box_count' => 2,
        ]);
});

// --- StowageMetrics ---

it('calcula el centro de gravedad ponderado por peso de la estiba', function (): void {
    $placements = [
        new PackedBox(0.0, 0.0, 0.0, 100.0, 100.0, 100.0, 'SKU-1', 'Caja 1', false, 1, 10.0),
        new PackedBox(100.0, 0.0, 0.0, 100.0, 100.0, 100.0, 'SKU-2', 'Caja 2', false, 2, 30.0),
    ];
    $metrics = StowageMetrics::fromPlacements($placements, 400.0, 200.0, 200.0);

    expect($metrics->hasCargo)->toBeTrue()
        // CG x = (10*50 + 30*150) / 40 = 125 cm.
        ->and($metrics->cgXCm)->toBe(125.0)
        ->and($metrics->cgLengthFraction)->toBe(0.3125)
        ->and($metrics->rearAxleShare)->toBe(0.3125)
        ->and($metrics->frontAxleShare)->toBe(0.6875);
});

it('cae a una estiba balanceada sin cajas', function (): void {
    $metrics = StowageMetrics::fromPlacements([], 400.0, 200.0, 200.0);

    expect($metrics->hasCargo)->toBeTrue()
        ->and($metrics->cgXCm)->toBeNull()
        ->and($metrics->frontAxleShare)->toBe(0.5)
        ->and($metrics->rearAxleShare)->toBe(0.5);
});

it('pondera por volumen cuando ninguna caja trae peso', function (): void {
    $placements = [
        new PackedBox(0.0, 0.0, 0.0, 100.0, 100.0, 100.0, 'SKU-1', 'Caja 1', false, 1, 0.0),
        new PackedBox(100.0, 0.0, 0.0, 100.0, 100.0, 100.0, 'SKU-2', 'Caja 2', false, 2, 0.0),
    ];
    $metrics = StowageMetrics::fromPlacements($placements, 400.0, 200.0, 200.0);

    // Volúmenes iguales → CG x en el medio de ambas cajas = 100 cm.
    expect($metrics->cgXCm)->toBe(100.0);
});

// --- VehicleClass ---

it('expone volúmenes y forma primitiva de una clase de vehículo', function (): void {
    $class = new VehicleClass('van', 'Van', 300.0, 160.0, 180.0, 1200.0);

    expect($class->interiorVolumeCm3())->toBe(300.0 * 160.0 * 180.0)
        ->and($class->interiorVolumeM3())->toBe(8.64)
        ->and($class->toArray())->toBe([
            'key' => 'van',
            'label' => 'Van',
            'length_cm' => 300.0,
            'width_cm' => 160.0,
            'height_cm' => 180.0,
            'payload_kg' => 1200.0,
            'volume_m3' => 8.64,
        ]);
});

// --- PublishDecision ---

it('describe la decisión de publicar o retener un plan', function (): void {
    $components = ['stops' => 1.0, 'vehicle' => 1.0, 'occupancy' => 1.0];

    $publish = PublishDecision::publish(1.0, $components);
    expect($publish->publishable)->toBeTrue()
        ->and($publish->reasons)->toBe([]);

    $hold = PublishDecision::hold(['sin ubicación', 'sobre capacidad'], 0.0, $components);
    expect($hold->publishable)->toBeFalse()
        ->and($hold->reasons)->toBe(['sin ubicación', 'sobre capacidad']);
});

// --- TruckLoadPlan ---

it('cuenta las unidades no colocadas por motivo del plan de carga', function (): void {
    $placements = [new PackedBox(0.0, 0.0, 0.0, 40.0, 30.0, 20.0, 'SKU-1', 'Caja 1', false, 1, 5.0)];
    $unplaced = [
        new UnfitBox('SKU-2', 'Caja 2', 3, UnfitBox::REASON_OVERFLOW),
        new UnfitBox('SKU-3', 'Caja 3', 2, UnfitBox::REASON_NO_DIMENSIONS),
    ];
    $plan = new TruckLoadPlan($placements, $unplaced, 5.0, 0.024, 0.5);

    expect($plan->fitsAll())->toBeFalse()
        ->and($plan->unplacedUnits())->toBe(5)
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_OVERFLOW))->toBe(3)
        ->and($plan->unplacedUnitsByReason(UnfitBox::REASON_NO_DIMENSIONS))->toBe(2);
});

it('arma un plan de carga vacío pero válido', function (): void {
    $conCajon = TruckLoadPlan::empty(true);
    expect($conCajon->fitsAll())->toBeTrue()
        ->and($conCajon->placements)->toBe([])
        ->and($conCajon->volumeUtilization)->toBe(0.0);

    $sinCajon = TruckLoadPlan::empty(false);
    expect($sinCajon->volumeUtilization)->toBeNull();
});

// --- Eventos del auto-planificador ---

it('expone nombre y carga del plan diario generado', function (): void {
    $event = new DailyPlanGenerated('run-1', '2026-11-10', 'builtin', 4, 20, 2);

    expect($event->eventName())->toBe('planning.plan_generated')
        ->and($event->payload())->toBe([
            'run_id' => 'run-1',
            'plan_date' => '2026-11-10',
            'strategy' => 'builtin',
            'trucks_planned' => 4,
            'stops_planned' => 20,
            'unassigned_count' => 2,
        ]);
});

it('expone nombre y carga de la solicitud de plan diario', function (): void {
    $event = new DailyPlanRequested('run-2', '2026-11-11', 'osrm');

    expect($event->eventName())->toBe('planning.auto_plan_requested')
        ->and($event->payload())->toBe([
            'run_id' => 'run-2',
            'plan_date' => '2026-11-11',
            'strategy' => 'osrm',
        ]);
});

it('expone nombre y carga de la parada quitada del plan', function (): void {
    $event = new StopRemovedFromPlan('plan-1', '2026-11-10', 'veh-1', 'ship-9', 7);

    expect($event->eventName())->toBe('planning.stop_removed_from_plan')
        ->and($event->payload())->toBe([
            'plan_id' => 'plan-1',
            'plan_date' => '2026-11-10',
            'vehicle_id' => 'veh-1',
            'shipment_id' => 'ship-9',
            'stop_count' => 7,
        ]);
});
