<?php

declare(strict_types=1);

// Smoke de los benchmarks de carga `perf:bench-*` (P1.1 del roadmap): son herramientas de laboratorio,
// no lógica de negocio. Se cubren sus ramas NO destructivas y seguras: la siembra en dry-run (sin
// --force no escribe) y la limpieza en dry-run (solo cuenta), más el camino de medición sobre un dataset
// vacío (avisa y sale OK). La medición con datos sembrados (--force) queda como techo: escribe millones
// de filas y mide latencias, fuera del alcance de un test unitario. Requiere la base logistics_test.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
});

it('perf:bench-telemetry mide sobre un dataset vacío y sale OK', function (): void {
    // Sin datos perf-bench sembrados, la medición avisa y termina sin reventar.
    expect($this->artisan('perf:bench-telemetry')->run())->toBe(0);
});

it('perf:bench-telemetry --seed sin --force es un dry-run que no escribe', function (): void {
    expect($this->artisan('perf:bench-telemetry', ['--seed' => true])->run())->toBe(0);
});

it('perf:bench-telemetry --cleanup sin --force solo cuenta', function (): void {
    expect($this->artisan('perf:bench-telemetry', ['--cleanup' => true])->run())->toBe(0);
});

it('perf:bench-shipments --seed sin --force es un dry-run que no escribe', function (): void {
    expect($this->artisan('perf:bench-shipments', ['--seed' => true])->run())->toBe(0);
});

it('perf:bench-shipments --cleanup sin --force solo cuenta', function (): void {
    expect($this->artisan('perf:bench-shipments', ['--cleanup' => true])->run())->toBe(0);
});

it('perf:bench-outbox --seed sin --force es un dry-run que no escribe', function (): void {
    expect($this->artisan('perf:bench-outbox', ['--seed' => true])->run())->toBe(0);
});

it('perf:bench-outbox --cleanup sin --force solo cuenta', function (): void {
    expect($this->artisan('perf:bench-outbox', ['--cleanup' => true])->run())->toBe(0);
});
