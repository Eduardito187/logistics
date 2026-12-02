<?php

declare(strict_types=1);

use Commerce\Accounts\Domain\ValueObject\BusinessSegment;
use Commerce\Accounts\Domain\ValueObject\BusinessTerms;
use Commerce\Accounts\Domain\ValueObject\PaymentTerm;
use Commerce\Accounts\Domain\ValueObject\TransportMode;

it('of construye las condiciones a partir de sus códigos', function (): void {
    $terms = BusinessTerms::of('corporate', 'net_30', 'own_fleet');

    expect($terms->segment)->toBe(BusinessSegment::Corporate)
        ->and($terms->paymentTerm)->toBe(PaymentTerm::Net30)
        ->and($terms->defaultTransportMode)->toBe(TransportMode::OwnFleet);
});

it('of es tolerante a la caja de los códigos', function (): void {
    $terms = BusinessTerms::of('WHOLESALE', 'Prepaid', 'Customer_Pickup_Own_Vehicle');

    expect($terms->segment)->toBe(BusinessSegment::Wholesale)
        ->and($terms->paymentTerm)->toBe(PaymentTerm::Prepaid)
        ->and($terms->defaultTransportMode)->toBe(TransportMode::CustomerPickupOwnVehicle);
});

it('toArray devuelve la forma primitiva', function (): void {
    $terms = BusinessTerms::of('wholesale', 'prepaid', 'third_party');

    expect($terms->toArray())->toBe([
        'segment' => 'wholesale',
        'payment_term' => 'prepaid',
        'default_transport_mode' => 'third_party',
    ]);
});

it('fromArray reconstituye las condiciones completas', function (): void {
    $terms = BusinessTerms::fromArray([
        'segment' => 'corporate',
        'payment_term' => 'net_60',
        'default_transport_mode' => 'own_fleet',
    ]);

    expect($terms)->not->toBeNull()
        ->and($terms->segment)->toBe(BusinessSegment::Corporate)
        ->and($terms->paymentTerm)->toBe(PaymentTerm::Net60);
});

it('fromArray devuelve null cuando falta alguna condición (cuenta B2C)', function (): void {
    expect(BusinessTerms::fromArray(['segment' => null, 'payment_term' => null, 'default_transport_mode' => null]))->toBeNull()
        ->and(BusinessTerms::fromArray(['segment' => 'corporate', 'payment_term' => 'net_30']))->toBeNull()
        ->and(BusinessTerms::fromArray([]))->toBeNull();
});
