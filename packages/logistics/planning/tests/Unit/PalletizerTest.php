<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Packing\Palletizer;
use Logistics\Planning\Domain\ValueObject\PackedBox;

/**
 * Crea una caja ubicada mínima para las pruebas (medidas en cm, ejes del cajón).
 */
function packedBox(float $x, float $y, float $z, float $l, float $w, float $h, int $order, float $weight = 10.0): PackedBox
{
    return new PackedBox(
        x: $x, y: $y, z: $z, l: $l, w: $w, h: $h,
        sku: 'SKU-'.$order, label: 'Product '.$order,
        rotated: false, loadOrder: $order, weightKg: $weight,
    );
}

it('groups boxes sharing a pallet cell into one pallet and stacks their height', function (): void {
    // Dos cajas apiladas en la misma celda (misma huella 0..40 / 0..40), una sobre otra.
    $boxes = [
        packedBox(0.0, 0.0, 0.0, 40.0, 40.0, 50.0, 1, 12.0),
        packedBox(0.0, 0.0, 50.0, 40.0, 40.0, 30.0, 2, 8.0),
    ];

    $result = (new Palletizer())->palletize($boxes);

    expect($result['pallets'])->toHaveCount(1)
        ->and($result['loose'])->toHaveCount(0);

    $pallet = $result['pallets'][0];
    expect($pallet->boxCount())->toBe(2)
        ->and($pallet->stackHeightCm)->toBe(80.0) // 50 + 30
        ->and($pallet->weightKg)->toBe(20.0)
        ->and($pallet->overHeight)->toBeFalse();
});

it('splits boxes in different floor cells into separate pallets', function (): void {
    // Celdas 120×100: una caja en (0,0) y otra en (130,0) caen en columnas distintas.
    $boxes = [
        packedBox(0.0, 0.0, 0.0, 100.0, 80.0, 60.0, 1),
        packedBox(130.0, 0.0, 0.0, 100.0, 80.0, 60.0, 2),
    ];

    $result = (new Palletizer())->palletize($boxes);

    expect($result['pallets'])->toHaveCount(2)
        ->and($result['loose'])->toHaveCount(0);
});

it('leaves boxes larger than the pallet footprint loose', function (): void {
    // 200×100 no entra en 120×100 ni girada.
    $boxes = [packedBox(0.0, 0.0, 0.0, 200.0, 100.0, 50.0, 1)];

    $result = (new Palletizer())->palletize($boxes);

    expect($result['pallets'])->toHaveCount(0)
        ->and($result['loose'])->toHaveCount(1);
});

it('flags a pallet whose stack exceeds the maximum height', function (): void {
    $boxes = [packedBox(0.0, 0.0, 0.0, 100.0, 80.0, 200.0, 1)];

    $result = (new Palletizer())->palletize($boxes);

    expect($result['pallets'])->toHaveCount(1)
        ->and($result['pallets'][0]->overHeight)->toBeTrue();
});

it('returns all boxes loose when the footprint is non positive', function (): void {
    $boxes = [packedBox(0.0, 0.0, 0.0, 40.0, 40.0, 40.0, 1)];

    $result = (new Palletizer())->palletize($boxes, 0.0, 100.0);

    expect($result['pallets'])->toHaveCount(0)
        ->and($result['loose'])->toHaveCount(1);
});
