<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;

/**
 * Value object PickupPoint: nodo obligatorio, coordenadas válidas solo si vienen ambas y no son el (0,0)
 * espurio, dirección en blanco → null.
 */
it('exige nodo de origen', function (): void {
    expect(fn () => PickupPoint::of('  '))
        ->toThrow(ReplenishmentException::class);
});

it('conserva coordenadas y dirección válidas', function (): void {
    $point = PickupPoint::of('node-1', -17.78, -63.18, '  Av. Siempre Viva  ');

    expect($point->nodeId)->toBe('node-1')
        ->and($point->lat)->toBe(-17.78)
        ->and($point->lng)->toBe(-63.18)
        ->and($point->address)->toBe('Av. Siempre Viva');
});

it('anula el (0,0) espurio como coordenada', function (): void {
    $point = PickupPoint::of('node-1', 0.0, 0.0);

    expect($point->lat)->toBeNull()
        ->and($point->lng)->toBeNull();
});

it('anula ambas coordenadas si falta una de las dos', function (): void {
    $point = PickupPoint::of('node-1', -17.78, null);

    expect($point->lat)->toBeNull()
        ->and($point->lng)->toBeNull();
});

it('convierte una dirección en blanco a null', function (): void {
    $point = PickupPoint::of('node-1', null, null, '   ');

    expect($point->address)->toBeNull();
});

it('reconstituye desde primitivos tolerando strings numéricos', function (): void {
    $point = PickupPoint::fromArray([
        'node_id' => 'node-2',
        'lat' => '-16.5',
        'lng' => '-68.15',
        'address' => 'Calle 1',
    ]);

    expect($point->lat)->toBe(-16.5)
        ->and($point->lng)->toBe(-68.15)
        ->and($point->toArray())->toBe([
            'node_id' => 'node-2',
            'lat' => -16.5,
            'lng' => -68.15,
            'address' => 'Calle 1',
        ]);
});
