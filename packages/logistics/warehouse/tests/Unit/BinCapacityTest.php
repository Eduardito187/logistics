<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\BinCapacityReader;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Service\BinCapacityGuard;
use Logistics\Warehouse\Domain\ValueObject\BinLoad;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;

/**
 * Lector de capacidad de prueba (W-005/W-078).
 */
function capReader(BinLoad $load): BinCapacityReader
{
    return new class($load) implements BinCapacityReader
    {
        public function __construct(private BinLoad $load) {}

        public function loadFor(string $locationId): BinLoad
        {
            return $this->load;
        }
    };
}

/**
 * Proveedor de perfil de SKU de prueba para la capacidad.
 */
function capProfiles(?float $unitWeightKg, ?float $unitVolumeM3): SkuProfileProvider
{
    return new class($unitWeightKg, $unitVolumeM3) implements SkuProfileProvider
    {
        public function __construct(private ?float $unitWeightKg, private ?float $unitVolumeM3) {}

        public function profileFor(string $sku, ?string $nodeId = null): SkuProfile
        {
            return SkuProfile::of(SkuProfile::PRIORITY_NORMAL, null, $this->unitVolumeM3, $this->unitWeightKg);
        }
    };
}

it('BinCapacityGuard deja pasar cuando entra en el peso y el volumen', function (): void {
    $guard = new BinCapacityGuard;

    expect(fn () => $guard->assertFits(new BinLoad(100.0, 10.0, 40.0, 4.0), 50.0, 5.0))
        ->not->toThrow(WarehouseException::class);
});

it('BinCapacityGuard rechaza cuando excede el peso', function (): void {
    $guard = new BinCapacityGuard;

    expect(fn () => $guard->assertFits(new BinLoad(100.0, null, 80.0, 0.0), 30.0, null))
        ->toThrow(WarehouseException::class);
});

it('BinCapacityGuard rechaza cuando excede el volumen', function (): void {
    $guard = new BinCapacityGuard;

    expect(fn () => $guard->assertFits(new BinLoad(null, 10.0, 0.0, 9.5), null, 1.0))
        ->toThrow(WarehouseException::class);
});

it('BinCapacityGuard no restringe cuando no hay capacidad declarada o no hay medida', function (): void {
    $guard = new BinCapacityGuard;

    expect(fn () => $guard->assertFits(new BinLoad(null, null, 999.0, 999.0), 999.0, 999.0))
        ->not->toThrow(WarehouseException::class)
        ->and(fn () => $guard->assertFits(new BinLoad(100.0, 10.0, 90.0, 9.0), null, null))
        ->not->toThrow(WarehouseException::class);
});

it('BinCapacityChecker aborta el put-away que sobrepasaría el peso del bin', function (): void {
    // Bin con 100 kg máx, 80 kg usados; el SKU pesa 10 kg/u → agregar 3 (=30 kg) excede.
    $checker = new BinCapacityChecker(
        capReader(new BinLoad(100.0, null, 80.0, 0.0)),
        capProfiles(10.0, null),
        new BinCapacityGuard,
    );

    expect(fn () => $checker->assertCanAdd('loc-1', 'SKU-1', 3, 'node-1'))
        ->toThrow(WarehouseException::class);
});

it('BinCapacityChecker permite cuando el bin no declara capacidad', function (): void {
    $checker = new BinCapacityChecker(
        capReader(new BinLoad(null, null, 0.0, 0.0)),
        capProfiles(10.0, 1.0),
        new BinCapacityGuard,
    );

    expect(fn () => $checker->assertCanAdd('loc-1', 'SKU-1', 1000, 'node-1'))
        ->not->toThrow(WarehouseException::class);
});

it('BinCapacityChecker no hace nada con cantidad no positiva', function (): void {
    $checker = new BinCapacityChecker(
        capReader(new BinLoad(1.0, 1.0, 1.0, 1.0)),
        capProfiles(10.0, 10.0),
        new BinCapacityGuard,
    );

    expect(fn () => $checker->assertCanAdd('loc-1', 'SKU-1', 0, 'node-1'))
        ->not->toThrow(WarehouseException::class);
});
