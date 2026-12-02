<?php

declare(strict_types=1);

use Logistics\Shipments\Domain\ValueObject\ShipmentStatus;

it('has PartiallyDelivered case with correct value', function (): void {
    expect(ShipmentStatus::PartiallyDelivered->value)->toBe('PARTIALLY_DELIVERED');
});

it('gives PartiallyDelivered a progress rank between InExecution and Delivered', function (): void {
    expect(ShipmentStatus::PartiallyDelivered->progressRank())->toBe(3)
        ->and(ShipmentStatus::InExecution->progressRank())->toBe(2)
        ->and(ShipmentStatus::Delivered->progressRank())->toBe(4);
});

it('PartiallyDelivered is not closed', function (): void {
    expect(ShipmentStatus::PartiallyDelivered->isClosed())->toBeFalse();
});

it('resolves PartiallyDelivered from loose case', function (): void {
    expect(ShipmentStatus::tryFromAnyCase('partially_delivered'))->toBe(ShipmentStatus::PartiallyDelivered)
        ->and(ShipmentStatus::tryFromAnyCase('PARTIALLY_DELIVERED'))->toBe(ShipmentStatus::PartiallyDelivered);
});
