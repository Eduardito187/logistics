<?php

declare(strict_types=1);

use Logistics\Planning\Application\Contract\TruckLoadDataProvider;
use Logistics\Planning\Application\Query\GetTruckLoadPlan\GetTruckLoadPlan;
use Logistics\Planning\Application\Query\GetTruckLoadPlan\GetTruckLoadPlanHandler;
use Logistics\Planning\Application\ReadModel\TruckLoadData;
use Logistics\Planning\Domain\Service\TruckLoadPlanner;
use Logistics\Planning\Domain\ValueObject\LoadItem;

/**
 * Proveedor de datos falso: devuelve una foto fija del cajón y de los bultos, sin tocar la base.
 */
function fakeTruckLoadProvider(?TruckLoadData $data): TruckLoadDataProvider
{
    return new class($data) implements TruckLoadDataProvider
    {
        public function __construct(private readonly ?TruckLoadData $data) {}

        public function forVehicleAndDate(string $vehicleId, string $planDate): ?TruckLoadData
        {
            return $this->data;
        }
    };
}

it('returns null when the vehicle does not exist', function (): void {
    $handler = new GetTruckLoadPlanHandler(fakeTruckLoadProvider(null), new TruckLoadPlanner);

    $view = $handler->handle(new GetTruckLoadPlan('veh-1', '2026-12-06'));

    expect($view)->toBeNull();
});

it('builds a primitive read model with boxes in meters and capacity percentages', function (): void {
    $data = new TruckLoadData(
        plate: 'ABC-123',
        cargoLengthCm: 100.0,
        cargoWidthCm: 100.0,
        cargoHeightCm: 100.0,
        capacityKg: 100.0,
        capacityM3: 1.0,
        items: [LoadItem::of('SKU-A', 'Box A', 50.0, 50.0, 50.0, 25.0, 1)],
        planExists: true,
    );
    $handler = new GetTruckLoadPlanHandler(fakeTruckLoadProvider($data), new TruckLoadPlanner);

    $view = $handler->handle(new GetTruckLoadPlan('veh-1', '2026-12-06'));

    expect($view)->not->toBeNull();
    $array = $view->toArray();

    expect($array['vehicle']['plate'])->toBe('ABC-123')
        ->and($array['vehicle']['cargo_l_cm'])->toBe(100.0)
        ->and($array['boxes'])->toHaveCount(1)
        // La caja está en METROS: esquina mínima en el origen, medidas 0.5 m.
        ->and($array['boxes'][0]['x'])->toBe(0.0)
        ->and($array['boxes'][0]['l'])->toBe(0.5)
        ->and($array['boxes'][0]['sku'])->toBe('SKU-A')
        ->and($array['boxes'][0]['order'])->toBe(1)
        // used_kg = 25, capacidad 100 → 25% de peso.
        ->and($array['weight_pct'])->toBe(0.25)
        // used_m3 = 0.125, capacidad 1.0 → 12.5% de volumen.
        ->and($array['used_m3'])->toBe(0.125)
        ->and($array['volume_pct'])->toBe(0.125)
        ->and($array['unplaced'])->toBe([])
        ->and($array['facts']['fits_all'])->toBeTrue()
        ->and($array['facts']['plan_exists'])->toBeTrue()
        ->and($array['facts']['has_cargo_dimensions'])->toBeTrue();
});

it('reports per-destination coverage and a center of gravity', function (): void {
    $data = new TruckLoadData(
        plate: 'MULTI-1',
        cargoLengthCm: 300.0,
        cargoWidthCm: 100.0,
        cargoHeightCm: 100.0,
        capacityKg: 500.0,
        capacityM3: 3.0,
        items: [
            LoadItem::of('SKU-A', 'Box A', 50.0, 50.0, 50.0, 10.0, 1, stopSequence: 1, destinationLabel: 'Alice'),
            LoadItem::of('SKU-B', 'Box B', 50.0, 50.0, 50.0, 10.0, 1, stopSequence: 2, destinationLabel: 'Bob'),
        ],
        planExists: true,
    );
    $handler = new GetTruckLoadPlanHandler(fakeTruckLoadProvider($data), new TruckLoadPlanner);

    $array = $handler->handle(new GetTruckLoadPlan('veh-1', '2026-12-06'))->toArray();

    expect($array['destinations'])->toHaveCount(2)
        // Ordenadas por secuencia de parada; ambas salen completas (cupo por completo).
        ->and($array['destinations'][0]['sequence'])->toBe(1)
        ->and($array['destinations'][0]['label'])->toBe('Alice')
        ->and($array['destinations'][0]['complete'])->toBeTrue()
        ->and($array['destinations'][1]['sequence'])->toBe(2)
        ->and($array['facts']['incomplete_destinations'])->toBe(0)
        // El centro de gravedad existe (hay peso) y el reparto por eje es coherente (fracciones 0..1).
        ->and($array['metrics']['cg_x_cm'])->toBeFloat()
        ->and($array['metrics']['cg_length_fraction'])->not->toBeNull()
        ->and($array['metrics']['front_axle_share'])->toBeGreaterThan(0.0)
        ->and($array['metrics']['rear_axle_share'])->toBeGreaterThan(0.0)
        ->and($array['metrics']['front_axle_share'] + $array['metrics']['rear_axle_share'])->toBeGreaterThan(0.99);

    // Cada caja lleva su peso y su parada para colorear por destino en el visor.
    expect($array['boxes'][0]['weight_kg'])->toBe(10.0)
        ->and($array['boxes'][0]['stop'])->toBeInt();
});

it('reports a valid empty read model when the plan has no items', function (): void {
    $data = new TruckLoadData(
        plate: 'XYZ-9',
        cargoLengthCm: 200.0,
        cargoWidthCm: 150.0,
        cargoHeightCm: 150.0,
        capacityKg: 500.0,
        capacityM3: 4.0,
        items: [],
        planExists: false,
    );
    $handler = new GetTruckLoadPlanHandler(fakeTruckLoadProvider($data), new TruckLoadPlanner);

    $array = $handler->handle(new GetTruckLoadPlan('veh-1', '2026-12-06'))->toArray();

    expect($array['boxes'])->toBe([])
        ->and($array['unplaced'])->toBe([])
        ->and($array['used_kg'])->toBe(0.0)
        ->and($array['volume_pct'])->toBe(0.0)
        ->and($array['facts']['plan_exists'])->toBeFalse();
});
