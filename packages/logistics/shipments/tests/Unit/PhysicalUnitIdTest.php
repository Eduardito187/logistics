<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Domain\ValueObject\PhysicalUnitId;

/**
 * Identidad tipada de una unidad física (bulto): UUID v7 bajo un tipo propio.
 */
it('generate() produce un UUID v7 válido', function (): void {
    $id = PhysicalUnitId::generate();

    expect($id)->toBeInstanceOf(PhysicalUnitId::class)
        ->and($id->uuid)->toBeInstanceOf(Uuid::class)
        ->and($id->toString())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/');
});

it('fromString hace round-trip con el valor', function (): void {
    $original = PhysicalUnitId::generate();
    $restored = PhysicalUnitId::fromString($original->toString());

    expect($restored->toString())->toBe($original->toString())
        ->and((string) $restored)->toBe($original->toString());
});

it('equals compara por valor dentro del mismo tipo', function (): void {
    $id = PhysicalUnitId::generate();
    $same = PhysicalUnitId::fromString($id->toString());
    $other = PhysicalUnitId::generate();

    expect($id->equals($same))->toBeTrue()
        ->and($id->equals($other))->toBeFalse();
});

it('fromUuid envuelve un Uuid existente', function (): void {
    $uuid = Uuid::generate();
    $id = PhysicalUnitId::fromUuid($uuid);

    expect($id->toString())->toBe($uuid->value);
});

it('fromString rechaza un valor que no es UUID', function (): void {
    expect(fn () => PhysicalUnitId::fromString('no-es-uuid'))->toThrow(InvalidArgumentException::class);
});
