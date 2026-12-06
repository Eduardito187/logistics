<?php

declare(strict_types=1);

use Logistics\Planning\Domain\Service\VolumetricPacker;
use Logistics\Planning\Domain\ValueObject\PackBox;
use Logistics\Planning\Domain\ValueObject\PackResult;

it('fits a box that physically goes into the cargo box', function (): void {
    $packer = new VolumetricPacker;

    // Cajón 100×100×100 cm; una caja 50×50×50: cabe de sobra.
    $result = $packer->pack(100.0, 100.0, 100.0, [PackBox::of(50.0, 50.0, 50.0)], true);

    expect($result->method)->toBe(PackResult::METHOD_VOLUMETRIC)
        ->and($result->fits)->toBeTrue()
        // Ocupación = (50^3) / (100^3) = 0.125.
        ->and($result->volumeUtilization)->toBe(0.125);
});

it('rejects a piece that is geometrically too long even though it passes the kg/m3 check', function (): void {
    $packer = new VolumetricPacker;

    // Cajón 100×100×100; una pieza 150×10×10: su volumen es ínfimo (pasaría kg/m3), pero es más larga
    // que cualquier lado del cajón → NO cabe físicamente en ninguna orientación del plano.
    $result = $packer->pack(100.0, 100.0, 100.0, [PackBox::of(150.0, 10.0, 10.0)], true);

    expect($result->method)->toBe(PackResult::METHOD_VOLUMETRIC)
        ->and($result->fits)->toBeFalse();
});

it('degrades to the heuristic when a box is missing a dimension', function (): void {
    $packer = new VolumetricPacker;

    // La caja no trae alto: no hay geometría posible → degrada y conserva el veredicto kg/m3 (true).
    $result = $packer->pack(100.0, 100.0, 100.0, [PackBox::of(50.0, 50.0, null)], true, 0.3);

    expect($result->method)->toBe(PackResult::METHOD_HEURISTIC)
        ->and($result->fits)->toBeTrue()
        ->and($result->volumeUtilization)->toBe(0.3);
});

it('degrades to the heuristic when the cargo box has no dimensions, keeping the kg/m3 verdict', function (): void {
    $packer = new VolumetricPacker;

    // Sin medidas del cajón: degrada. El veredicto es el de kg/m3 (aquí false).
    $result = $packer->pack(null, null, null, [PackBox::of(50.0, 50.0, 50.0)], false, 0.9);

    expect($result->method)->toBe(PackResult::METHOD_HEURISTIC)
        ->and($result->fits)->toBeFalse()
        ->and($result->volumeUtilization)->toBe(0.9);
});

it('rejects when the boxes volume alone already exceeds the cargo volume', function (): void {
    $packer = new VolumetricPacker;

    // Dos cajas de 80×80×80 (512.000 cm³ c/u = 1.024.000) contra un cajón de 1.000.000 cm³: ni por volumen.
    $result = $packer->pack(100.0, 100.0, 100.0, [PackBox::of(80.0, 80.0, 80.0, 2)], true);

    expect($result->method)->toBe(PackResult::METHOD_VOLUMETRIC)
        ->and($result->fits)->toBeFalse()
        ->and($result->volumeUtilization)->toBe(1.0);
});

it('stacks several boxes across shelves and layers when they fit', function (): void {
    $packer = new VolumetricPacker;

    // Cuatro cajas 50×50×50 en un cajón 100×100×100: entran dos por estante y dos capas → caben.
    $result = $packer->pack(100.0, 100.0, 100.0, [PackBox::of(50.0, 50.0, 50.0, 8)], true);

    expect($result->fits)->toBeTrue()
        ->and($result->volumeUtilization)->toBe(1.0);
});

it('uses in-plane rotation to fit a box that only goes in rotated', function (): void {
    $packer = new VolumetricPacker;

    // Cajón 120×60×50; caja 60×110×40: en su orientación (60 ancho, 110 profundidad) no entra (110>60),
    // pero rotada (110 ancho, 60 profundidad) sí (110<120, 60<=60). Debe caber.
    $result = $packer->pack(120.0, 60.0, 50.0, [PackBox::of(60.0, 110.0, 40.0)], true);

    expect($result->fits)->toBeTrue();
});
