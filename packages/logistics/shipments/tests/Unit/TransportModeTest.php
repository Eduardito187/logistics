<?php

declare(strict_types=1);

use Logistics\Shipments\Domain\ValueObject\TransportMode;

it('has the three transport modes with their contract values', function (): void {
    expect(TransportMode::OwnFleet->value)->toBe('own_fleet')
        ->and(TransportMode::ThirdParty->value)->toBe('third_party')
        ->and(TransportMode::CustomerPickupOwnVehicle->value)->toBe('customer_pickup_own_vehicle');
});

it('defaults to own fleet', function (): void {
    expect(TransportMode::default())->toBe(TransportMode::OwnFleet);
});

it('resolves from loose case (API / account default / event)', function (): void {
    expect(TransportMode::tryFromLoose('CUSTOMER_PICKUP_OWN_VEHICLE'))->toBe(TransportMode::CustomerPickupOwnVehicle)
        ->and(TransportMode::tryFromLoose(' own_fleet '))->toBe(TransportMode::OwnFleet)
        ->and(TransportMode::tryFromLoose('Third_Party'))->toBe(TransportMode::ThirdParty)
        ->and(TransportMode::tryFromLoose('unknown'))->toBeNull()
        ->and(TransportMode::tryFromLoose(null))->toBeNull();
});

it('knows when it is the customer-pickup-own-vehicle case', function (): void {
    expect(TransportMode::CustomerPickupOwnVehicle->isCustomerPickupOwnVehicle())->toBeTrue()
        ->and(TransportMode::OwnFleet->isCustomerPickupOwnVehicle())->toBeFalse()
        ->and(TransportMode::ThirdParty->isCustomerPickupOwnVehicle())->toBeFalse();
});
