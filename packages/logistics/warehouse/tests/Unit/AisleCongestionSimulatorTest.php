<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\AisleCongestionSimulator;
use Logistics\Warehouse\Domain\ValueObject\AisleCongestionEstimate;

/**
 * Bin de prueba para el simulador de congestión (AI-003): solo lo que lee el simulador.
 *
 * @return array{aisle: ?string, occupied_qty: int, rotation_class: ?string}
 */
function congestionBin(?string $aisle, int $occupiedQty, ?string $rotation): array
{
    return ['aisle' => $aisle, 'occupied_qty' => $occupiedQty, 'rotation_class' => $rotation];
}

it('estima más congestión en el pasillo con rotación caliente y mucha unidad', function (): void {
    $simulator = new AisleCongestionSimulator;
    $estimates = $simulator->simulate([
        congestionBin('HOT', 10, 'A'),
        congestionBin('COLD', 1, 'C'),
    ]);

    // 2 pasillos × 3 ventanas del perfil por defecto.
    expect($estimates)->toHaveCount(6)
        ->and($estimates[0])->toBeInstanceOf(AisleCongestionEstimate::class)
        ->and($estimates[0]->aisle)->toBe('HOT')
        ->and($estimates[0]->level)->toBe(AisleCongestionEstimate::LEVEL_CRITICAL);

    // El pasillo frío en una ventana base queda en nivel bajo.
    $coldLow = array_values(array_filter(
        $estimates,
        static fn (AisleCongestionEstimate $e): bool => $e->aisle === 'COLD' && $e->window === 'morning',
    ));
    expect($coldLow[0]->level)->toBe(AisleCongestionEstimate::LEVEL_LOW);
});

it('clasifica los niveles por bandas del índice', function (): void {
    $simulator = new AisleCongestionSimulator;
    // 1 pasillo, 1 frente (capacity 1), throughput 8; rotación C (peso 1). load = qty.
    // Ventana con multiplicador 1.0 → index = qty / 8.
    $single = [['window' => 'w', 'multiplier' => 1.0]];

    $moderate = $simulator->simulate([congestionBin('M', 7, 'C')], $single); // 7/8 = 0.875 → moderate
    $high = $simulator->simulate([congestionBin('H', 9, 'C')], $single);      // 9/8 = 1.125 → high
    $low = $simulator->simulate([congestionBin('L', 2, 'C')], $single);       // 2/8 = 0.25 → low

    expect($moderate[0]->level)->toBe(AisleCongestionEstimate::LEVEL_MODERATE)
        ->and($high[0]->level)->toBe(AisleCongestionEstimate::LEVEL_HIGH)
        ->and($low[0]->level)->toBe(AisleCongestionEstimate::LEVEL_LOW);
});

it('ignora bins sin stock y agrupa los sin pasillo en "unassigned"', function (): void {
    $simulator = new AisleCongestionSimulator;
    $estimates = $simulator->simulate([
        congestionBin(null, 5, 'A'),
        congestionBin('1', 0, 'A'), // sin stock → no cuenta
    ], [['window' => 'w', 'multiplier' => 1.0]]);

    expect($estimates)->toHaveCount(1)
        ->and($estimates[0]->aisle)->toBe('unassigned');
});

it('estima el cuello de botella del muelle con la carga total del nodo', function (): void {
    $simulator = new AisleCongestionSimulator;
    $dock = $simulator->dockBottleneck([
        congestionBin('1', 10, 'A'), // peso 3 × 10 = 30
        congestionBin('2', 2, 'C'),  // peso 1 × 2 = 2
    ], 2, [['window' => 'w', 'multiplier' => 1.0]]);

    // load total 32, puertas 2, throughput 8 → 32 / (2*8) = 2.0 → critical.
    expect($dock)->toHaveCount(1)
        ->and($dock[0]->aisle)->toBe('dock')
        ->and($dock[0]->pickLoad)->toBe(32.0)
        ->and($dock[0]->congestionIndex)->toBe(2.0)
        ->and($dock[0]->level)->toBe(AisleCongestionEstimate::LEVEL_CRITICAL);
});
