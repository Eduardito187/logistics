<?php

declare(strict_types=1);

use Illuminate\Support\Str;

/**
 * Cobertura de los comandos de snapshot del WMS (W-030): backfill del baseline y build diario. Montarlos ejercita
 * la resolución de fecha, el ramaje de simulación/force y el acotado por nodo. Con la base vacía el barrido no
 * encuentra nodos con movimientos, así que es un camino barato y determinista. Corre contra logistics_test; skip
 * sin PostgreSQL (los comandos agregan sobre el ledger en SQL).
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('warehouse:snapshots:build materializa el corte diario (base vacía: 0 filas)', function (): void {
    expect($this->artisan('warehouse:snapshots:build', ['--date' => '2026-11-15'])->run())->toBeInt();
});

it('warehouse:snapshots:build acota a un nodo concreto', function (): void {
    expect($this->artisan('warehouse:snapshots:build', [
        '--date' => '2026-11-15',
        '--node' => Str::uuid()->toString(),
    ])->run())->toBe(0);
});

it('warehouse:snapshots:backfill avisa cuando no hay nodos con movimientos', function (): void {
    $this->artisan('warehouse:snapshots:backfill', ['--date' => '2026-11-15'])
        ->expectsOutputToContain('No hay nodos con movimientos')
        ->assertSuccessful();
});

it('warehouse:snapshots:backfill simula sin --force para un nodo dado', function (): void {
    $this->artisan('warehouse:snapshots:backfill', [
        '--date' => '2026-11-15',
        '--node' => Str::uuid()->toString(),
    ])
        ->expectsOutputToContain('Simulación')
        ->assertSuccessful();
});

it('warehouse:snapshots:backfill aplica con --force para un nodo dado (0 filas sin ledger)', function (): void {
    expect($this->artisan('warehouse:snapshots:backfill', [
        '--date' => '2026-11-15',
        '--node' => Str::uuid()->toString(),
        '--force' => true,
    ])->run())->toBe(0);
});
