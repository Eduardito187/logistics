<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\SlottingAdvisor;
use Logistics\Warehouse\Domain\ValueObject\SlottingMove;

/**
 * Bin de prueba para el slotting (AI-001): shape mínimo del layout, con overrides por nombre.
 *
 * @param  list<array{sku: string, name: string, qty: int}>                                                                                                                                                                                 $contents
 * @return array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, pos_x: ?float, pos_y: ?float, occupied_qty: int, rotation_class: ?string, contents: list<array{sku: string, name: string, qty: int}>}
 */
function slottingBin(
    string $code,
    ?float $posX,
    ?float $posY,
    int $occupiedQty = 0,
    ?string $rotation = null,
    array $contents = [],
): array {
    return [
        'location_id' => 'loc-'.$code,
        'code' => $code,
        'path_label' => 'Zone A / '.$code,
        'zone' => 'A',
        'aisle' => '1',
        'pos_x' => $posX,
        'pos_y' => $posY,
        'occupied_qty' => $occupiedQty,
        'rotation_class' => $rotation,
        'contents' => $contents,
    ];
}

it('adelanta un SKU caliente lejano hacia un bin frío más cercano a la salida', function (): void {
    $advisor = new SlottingAdvisor;
    $moves = $advisor->suggest([
        slottingBin('FAR', 10.0, 0.0, 5, 'A', [['sku' => 'SKU1', 'name' => 'Drill', 'qty' => 5]]),
        slottingBin('NEAR', 2.0, 0.0, 0, 'C'),
    ], 0.0, 0.0);

    expect($moves)->toHaveCount(1)
        ->and($moves[0])->toBeInstanceOf(SlottingMove::class)
        ->and($moves[0]->fromCode)->toBe('FAR')
        ->and($moves[0]->toCode)->toBe('NEAR')
        ->and($moves[0]->productLabel)->toBe('Drill (SKU1)')
        ->and($moves[0]->gainScore)->toBe(8.0)
        ->and($moves[0]->reason)->toContain('Class A SKU');
});

it('no sugiere nada sin coordenadas de salida', function (): void {
    $advisor = new SlottingAdvisor;
    $moves = $advisor->suggest([
        slottingBin('FAR', 10.0, 0.0, 5, 'A', [['sku' => 'SKU1', 'name' => 'Drill', 'qty' => 5]]),
        slottingBin('NEAR', 2.0, 0.0, 0, 'C'),
    ], null, null);

    expect($moves)->toBe([]);
});

it('no sugiere mover si no hay un destino más cercano que el bin caliente', function (): void {
    $advisor = new SlottingAdvisor;
    // El único destino frío está MÁS LEJOS que el caliente: no mejora, no se sugiere.
    $moves = $advisor->suggest([
        slottingBin('HOT', 2.0, 0.0, 5, 'A', [['sku' => 'SKU1', 'name' => 'Drill', 'qty' => 5]]),
        slottingBin('COLD', 20.0, 0.0, 0, 'C'),
    ], 0.0, 0.0);

    expect($moves)->toBe([]);
});

it('ordena las sugerencias por mayor ganancia y respeta el tope', function (): void {
    $advisor = new SlottingAdvisor;
    $moves = $advisor->suggest([
        slottingBin('HOT1', 30.0, 0.0, 5, 'A', [['sku' => 'S1', 'name' => 'A', 'qty' => 5]]),
        slottingBin('HOT2', 12.0, 0.0, 5, 'A', [['sku' => 'S2', 'name' => 'B', 'qty' => 5]]),
        slottingBin('T1', 1.0, 0.0, 0, 'C'),
        slottingBin('T2', 2.0, 0.0, 0, 'C'),
    ], 0.0, 0.0, 1);

    // HOT1 está más lejos → mayor ganancia → única sugerencia con limit=1.
    expect($moves)->toHaveCount(1)
        ->and($moves[0]->fromCode)->toBe('HOT1');
});

it('nunca usa "bulto": etiqueta con nombre y SKU', function (): void {
    $advisor = new SlottingAdvisor;
    $moves = $advisor->suggest([
        slottingBin('FAR', 10.0, 0.0, 3, 'B', [['sku' => 'SKU9', 'name' => 'Hammer', 'qty' => 3]]),
        slottingBin('NEAR', 1.0, 0.0, 0, 'C'),
    ], 0.0, 0.0);

    expect($moves[0]->productLabel)->toBe('Hammer (SKU9)')
        ->and($moves[0]->productLabel)->not->toContain('bulto');
});
