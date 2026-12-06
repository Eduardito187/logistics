<?php

declare(strict_types=1);

use Logistics\Shipments\Domain\ValueObject\ServiceLevel;

it('has the three service levels with their contract values', function (): void {
    expect(ServiceLevel::Standard->value)->toBe('standard')
        ->and(ServiceLevel::Express->value)->toBe('express')
        ->and(ServiceLevel::SameDay->value)->toBe('same_day');
});

it('defaults to standard', function (): void {
    expect(ServiceLevel::default())->toBe(ServiceLevel::Standard);
});

it('resolves from loose case (API / event)', function (): void {
    expect(ServiceLevel::tryFromLoose('EXPRESS'))->toBe(ServiceLevel::Express)
        ->and(ServiceLevel::tryFromLoose(' same_day '))->toBe(ServiceLevel::SameDay)
        ->and(ServiceLevel::tryFromLoose('Standard'))->toBe(ServiceLevel::Standard)
        ->and(ServiceLevel::tryFromLoose('unknown'))->toBeNull()
        ->and(ServiceLevel::tryFromLoose(null))->toBeNull();
});

it('knows when it is a priority level (express or same day)', function (): void {
    expect(ServiceLevel::Express->isPriority())->toBeTrue()
        ->and(ServiceLevel::SameDay->isPriority())->toBeTrue()
        ->and(ServiceLevel::Standard->isPriority())->toBeFalse();
});
