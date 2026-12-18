<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\DeviceContext;
use Logistics\Execution\Domain\ValueObject\ShelfLocation;

/*
| VO de la ubicación en estante vigente de un bulto recibido. Se prueba el named constructor of():
| recorta espacios, exige unitId y ubicación no vacíos y topea el largo en MAX_LENGTH.
*/

const SHELF_LOCATION_AT = '2026-12-17T09:00:00+00:00';

it('fija la ubicación en estante de un bulto recortando espacios', function (): void {
    $locatedAt = new DateTimeImmutable(SHELF_LOCATION_AT);
    $by = DeviceContext::of('device-1', 'user-1');

    $shelf = ShelfLocation::of('  unit-9  ', '  A-03-2  ', $locatedAt, $by);

    expect($shelf->unitId)->toBe('unit-9')
        ->and($shelf->location)->toBe('A-03-2')
        ->and($shelf->locatedAt)->toBe($locatedAt)
        ->and($shelf->by)->toBe($by);
});

it('acepta una ubicación de largo exacto MAX_LENGTH', function (): void {
    $value = str_repeat('A', ShelfLocation::MAX_LENGTH);

    $shelf = ShelfLocation::of('unit-9', $value, new DateTimeImmutable(SHELF_LOCATION_AT), DeviceContext::of('device-1', 'user-1'));

    expect($shelf->location)->toBe($value);
});

it('rechaza un unitId vacío', function (): void {
    ShelfLocation::of('   ', 'A-03-2', new DateTimeImmutable(SHELF_LOCATION_AT), DeviceContext::of('device-1', 'user-1'));
})->throws(ExecutionException::class);

it('rechaza una ubicación vacía', function (): void {
    ShelfLocation::of('unit-9', '   ', new DateTimeImmutable(SHELF_LOCATION_AT), DeviceContext::of('device-1', 'user-1'));
})->throws(ExecutionException::class);

it('rechaza una ubicación que supera MAX_LENGTH', function (): void {
    $value = str_repeat('A', ShelfLocation::MAX_LENGTH + 1);

    ShelfLocation::of('unit-9', $value, new DateTimeImmutable(SHELF_LOCATION_AT), DeviceContext::of('device-1', 'user-1'));
})->throws(ExecutionException::class);
