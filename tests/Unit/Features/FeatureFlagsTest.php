<?php

declare(strict_types=1);

use App\Features\FeatureFlags;

/**
 * Unidad del cálculo de resolución de feature flags (ADR 013): decisión PURA, sin base de datos. Se
 * prueba `evaluate()` (la fila ya cargada o null) y `bucket()` (el despliegue determinista por porcentaje).
 */
beforeEach(function (): void {
    $this->flags = new FeatureFlags();
});

it('falls back to the default when the flag does not exist', function (): void {
    expect($this->flags->evaluate(null, 'missing', null, false))->toBeFalse();
    expect($this->flags->evaluate(null, 'missing', null, true))->toBeTrue();
});

it('is off when the master switch is disabled, whatever the rollout', function (): void {
    $row = ['enabled' => false, 'rollout_percentage' => 100];

    expect($this->flags->evaluate($row, 'x', 'user-1', true))->toBeFalse();
});

it('is on for everyone at 100%', function (): void {
    $row = ['enabled' => true, 'rollout_percentage' => 100];

    expect($this->flags->evaluate($row, 'x', 'user-1', false))->toBeTrue();
    expect($this->flags->evaluate($row, 'x', null, false))->toBeTrue();
});

it('is off for everyone at 0% even when enabled', function (): void {
    $row = ['enabled' => true, 'rollout_percentage' => 0];

    expect($this->flags->evaluate($row, 'x', 'user-1', false))->toBeFalse();
    expect($this->flags->evaluate($row, 'x', 'user-2', false))->toBeFalse();
});

it('buckets every scope key into 0..99', function (): void {
    foreach (['a', 'b', 'user-123', '', 'órdenes'] as $key) {
        $bucket = $this->flags->bucket('demand_forecast', $key);
        expect($bucket)->toBeGreaterThanOrEqual(0)->toBeLessThan(100);
    }
});

it('is deterministic: same scope key yields the same decision', function (): void {
    $row = ['enabled' => true, 'rollout_percentage' => 37];

    $first = $this->flags->evaluate($row, 'demand_forecast', 'user-42', false);
    $second = $this->flags->evaluate($row, 'demand_forecast', 'user-42', false);

    expect($second)->toBe($first);
    // Y coincide con la regla del cubo: dentro del porcentaje ⇔ activo.
    expect($first)->toBe($this->flags->bucket('demand_forecast', 'user-42') < 37);
});

it('ramps monotonically: a key active at a lower rollout stays active at a higher one', function (): void {
    $name = 'eta_traffic_aware';
    $key = 'route-7';
    $bucket = $this->flags->bucket($name, $key);

    // Justo por encima del cubo lo deja fuera; justo por encima inclusivo lo mete.
    $outside = ['enabled' => true, 'rollout_percentage' => $bucket];
    $inside = ['enabled' => true, 'rollout_percentage' => $bucket + 1];

    expect($this->flags->evaluate($outside, $name, $key, false))->toBeFalse();
    expect($this->flags->evaluate($inside, $name, $key, false))->toBeTrue();
});
