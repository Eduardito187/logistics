<?php

declare(strict_types=1);

use Commerce\Catalog\Domain\ValueObject\SupplierRef;

it('SupplierRef::of normaliza campos y toma los vacíos como null', function (): void {
    $ref = SupplierRef::of('  ACME-01  ', '  Acme S.A.  ');

    expect($ref->code)->toBe('ACME-01')
        ->and($ref->name)->toBe('Acme S.A.')
        ->and($ref->isEmpty())->toBeFalse()
        ->and($ref->toArray())->toBe(['code' => 'ACME-01', 'name' => 'Acme S.A.']);

    $empty = SupplierRef::of('   ', null);
    expect($empty->isEmpty())->toBeTrue()
        ->and($empty->code)->toBeNull()
        ->and($empty->name)->toBeNull();
});

it('SupplierRef::empty es vacío y SupplierRef::fromArray reconstituye', function (): void {
    expect(SupplierRef::empty()->isEmpty())->toBeTrue();

    $ref = SupplierRef::fromArray(['code' => 'S-1', 'name' => null]);
    expect($ref->code)->toBe('S-1')
        ->and($ref->name)->toBeNull();
});

it('SupplierRef compara por valor', function (): void {
    $a = SupplierRef::of('S-1', 'Proveedor');
    $b = SupplierRef::of('S-1', 'Proveedor');
    $c = SupplierRef::of('S-2', 'Proveedor');

    expect($a->equals($b))->toBeTrue()
        ->and($a->equals($c))->toBeFalse();
});
