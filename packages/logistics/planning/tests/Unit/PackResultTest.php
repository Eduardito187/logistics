<?php

declare(strict_types=1);

use Logistics\Planning\Domain\ValueObject\PackResult;

it('builds a volumetric result', function (): void {
    $result = PackResult::volumetric(true, 0.42);

    expect($result->fits)->toBeTrue()
        ->and($result->method)->toBe(PackResult::METHOD_VOLUMETRIC)
        ->and($result->isVolumetric())->toBeTrue()
        ->and($result->volumeUtilization)->toBe(0.42);
});

it('builds a heuristic result defaulting the utilization to zero', function (): void {
    $result = PackResult::heuristic(false);

    expect($result->fits)->toBeFalse()
        ->and($result->method)->toBe(PackResult::METHOD_HEURISTIC)
        ->and($result->isVolumetric())->toBeFalse()
        ->and($result->volumeUtilization)->toBe(0.0);
});

it('clamps the utilization into the 0..1 range', function (): void {
    expect(PackResult::volumetric(true, 1.5)->volumeUtilization)->toBe(1.0)
        ->and(PackResult::volumetric(true, -0.2)->volumeUtilization)->toBe(0.0);
});
