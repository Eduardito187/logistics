<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;

/**
 * VO de la ruta física: normaliza (trim + mayúsculas), exige zona y colapsa los niveles vacíos a null.
 */
it('normaliza la ruta a mayúsculas y recorta espacios', function (): void {
    $path = LocationPath::of(' a ', ' 01 ', 'r3', ' b ');

    expect($path->zone)->toBe('A')
        ->and($path->aisle)->toBe('01')
        ->and($path->rack)->toBe('R3')
        ->and($path->bin)->toBe('B')
        ->and($path->label())->toBe('A · 01 · R3 · B');
});

it('deja en null los niveles opcionales vacíos', function (): void {
    $path = LocationPath::of('A', '', null, '   ');

    expect($path->aisle)->toBeNull()
        ->and($path->rack)->toBeNull()
        ->and($path->bin)->toBeNull()
        ->and($path->label())->toBe('A');
});

it('exige la zona', function (): void {
    expect(fn () => LocationPath::of('  '))->toThrow(WarehouseException::class);
});

it('compara por igualdad estructural', function (): void {
    expect(LocationPath::of('A', '01')->equals(LocationPath::of('a', ' 01 ')))->toBeTrue()
        ->and(LocationPath::of('A', '01')->equals(LocationPath::of('A', '02')))->toBeFalse();
});
