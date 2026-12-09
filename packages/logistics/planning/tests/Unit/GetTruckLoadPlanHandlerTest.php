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
