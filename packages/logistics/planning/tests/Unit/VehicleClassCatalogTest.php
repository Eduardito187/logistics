<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Packing\VehicleClassCatalog;

it('exposes the standard vehicle classes with dimensions in centimeters', function (): void {
    $all = VehicleClassCatalog::all();
    $keys = array_map(static fn ($class): string => $class->key, $all);

    expect($keys)->toContain('van', 'truck', 'trailer', 'container_20', 'container_40', 'motorcycle', 'tricycle');
});

it('finds a class by its stable key and computes its volume in cubic meters', function (): void {
    $truck = VehicleClassCatalog::byKey('truck');

    expect($truck)->not->toBeNull()
        ->and($truck->interiorLengthCm)->toBe(600.0)
        // 600 * 240 * 240 cm³ = 34.56 m³.
        ->and(round($truck->interiorVolumeM3(), 2))->toBe(34.56);
});

it('returns null for an unknown key', function (): void {
    expect(VehicleClassCatalog::byKey('spaceship'))->toBeNull();
});

it('matches a vehicle to the nearest standard class by interior volume', function (): void {
    // Medidas cercanas a un furgón (300×160×170).
    $nearest = VehicleClassCatalog::nearest(305.0, 158.0, 172.0);

    expect($nearest)->not->toBeNull()
        ->and($nearest->key)->toBe('van');
});

it('returns no nearest class when a dimension is missing or non positive', function (): void {
    expect(VehicleClassCatalog::nearest(null, 100.0, 100.0))->toBeNull()
        ->and(VehicleClassCatalog::nearest(100.0, 0.0, 100.0))->toBeNull();
});
