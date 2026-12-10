<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Service\RotationClassifier;

/**
 * Política de rotación A/B/C por velocidad de salida (heatmap del gemelo 3D, frente A2).
 */
it('rankea por salidas y corta A=20% / B=30% / C=resto', function (): void {
    // 10 ubicaciones con salidas decrecientes: A = 2 (20%), B = 3 (30%), C = 5 (resto).
    $out = [];
    foreach (range(1, 10) as $i) {
        $out["loc-{$i}"] = (11 - $i) * 10; // loc-1 la más caliente … loc-10 la más fría
    }

    $classes = RotationClassifier::classify($out);

    expect($classes['loc-1'])->toBe('A')
        ->and($classes['loc-2'])->toBe('A')
        ->and($classes['loc-3'])->toBe('B')
        ->and($classes['loc-4'])->toBe('B')
        ->and($classes['loc-5'])->toBe('B')
        ->and($classes['loc-6'])->toBe('C')
        ->and($classes['loc-10'])->toBe('C')
        ->and(array_count_values($classes))->toBe(['A' => 2, 'B' => 3, 'C' => 5]);
});

it('excluye del ranking las ubicaciones sin salidas (quedan sin clase)', function (): void {
    $classes = RotationClassifier::classify([
        'con-salida' => 5,
        'sin-salida' => 0,
    ]);

    expect($classes)->toHaveKey('con-salida')
        ->and($classes)->not->toHaveKey('sin-salida')
        ->and($classes['con-salida'])->toBe('A');
});

it('devuelve mapa vacío cuando ninguna ubicación tuvo salidas', function (): void {
    expect(RotationClassifier::classify([]))->toBe([])
        ->and(RotationClassifier::classify(['a' => 0, 'b' => 0]))->toBe([]);
});

it('desempata por id de ubicación de forma determinista', function (): void {
    // Tres ubicaciones con la MISMA salida: A=1, B=1, C=1; el orden se fija por id ascendente.
    $classes = RotationClassifier::classify(['c' => 5, 'a' => 5, 'b' => 5]);

    expect($classes)->toBe(['a' => 'A', 'b' => 'B', 'c' => 'C']);
});
