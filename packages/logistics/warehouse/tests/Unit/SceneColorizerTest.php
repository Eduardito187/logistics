<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;

/**
 * El colorizador discretiza la métrica elegida a un bucket y su color; base del color por bin y de los
 * materiales del glTF (uno por bucket).
 */
function sceneColorMetric(array $overrides = []): array
{
    return array_merge(
        ['occupancy' => null, 'occupied_qty' => 0, 'rotation_class' => null, 'age_days' => null],
        $overrides,
    );
}

it('reconoce los modos soportados y cae a occupancy ante uno inválido', function (): void {
    expect(SceneColorizer::isMode('occupancy'))->toBeTrue()
        ->and(SceneColorizer::isMode('rotation'))->toBeTrue()
        ->and(SceneColorizer::isMode('aging'))->toBeTrue()
        ->and(SceneColorizer::isMode('bogus'))->toBeFalse()
        ->and((new SceneColorizer('bogus'))->mode())->toBe('occupancy');
});

it('ocupación: sin dato cae al bucket 0; con unidades sin medir al último paso', function (): void {
    $c = new SceneColorizer('occupancy');

    expect($c->bucketFor(sceneColorMetric()))->toBe(0)
        ->and($c->bucketFor(sceneColorMetric(['occupied_qty' => 3])))->toBe(6)
        ->and($c->bucketFor(sceneColorMetric(['occupancy' => 0.0])))->toBe(1)
        ->and($c->bucketFor(sceneColorMetric(['occupancy' => 0.5])))->toBe(4)
        ->and($c->bucketFor(sceneColorMetric(['occupancy' => 1.0])))->toBe(6);
});

it('rotación: A/B/C a 1/2/3 y sin clase a 0', function (): void {
    $c = new SceneColorizer('rotation');

    expect($c->bucketFor(sceneColorMetric(['rotation_class' => 'A'])))->toBe(1)
        ->and($c->bucketFor(sceneColorMetric(['rotation_class' => 'b'])))->toBe(2)
        ->and($c->bucketFor(sceneColorMetric(['rotation_class' => 'C'])))->toBe(3)
        ->and($c->bucketFor(sceneColorMetric()))->toBe(0);
});

it('antigüedad: por cortes de días (7/30/90) y sin dato a 0', function (): void {
    $c = new SceneColorizer('aging');

    expect($c->bucketFor(sceneColorMetric(['age_days' => 3])))->toBe(1)
        ->and($c->bucketFor(sceneColorMetric(['age_days' => 20])))->toBe(2)
        ->and($c->bucketFor(sceneColorMetric(['age_days' => 60])))->toBe(3)
        ->and($c->bucketFor(sceneColorMetric(['age_days' => 200])))->toBe(4)
        ->and($c->bucketFor(sceneColorMetric()))->toBe(0);
});

it('devuelve un color hex por bucket y gris para un bucket fuera de la paleta', function (): void {
    $c = new SceneColorizer('occupancy');

    expect($c->colorFor(0))->toBe('#9ca3af')
        ->and($c->colorFor(4))->toStartWith('#')
        ->and($c->colorFor(99))->toBe('#9ca3af')
        ->and($c->palette())->toHaveCount(7);
});
