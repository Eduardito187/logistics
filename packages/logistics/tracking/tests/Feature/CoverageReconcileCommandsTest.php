<?php

declare(strict_types=1);

/**
 * Cobertura de los comandos de reconciliación de seguimiento (Patrón 4 del brief): ponen al día las fechas
 * (`reconcile-dates`) y reproyectan desde las entregas de execution (`reconcile-from-execution`). Se corre
 * el dry-run (sin --force) y la aplicación (con --force) sobre una base vacía: el camino de simulación y el
 * de aplicación quedan ejercitados sin datos que romper.
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('reconcilia las fechas en modo simulación', function (): void {
    expect($this->artisan('logistics:tracking:reconcile-dates')->run())->toBe(0);
});

it('reconcilia las fechas aplicando los cambios', function (): void {
    expect($this->artisan('logistics:tracking:reconcile-dates', ['--force' => true])->run())->toBe(0);
});

it('reproyecta desde execution en modo simulación', function (): void {
    expect($this->artisan('logistics:tracking:reconcile-from-execution')->run())->toBe(0);
});

it('reproyecta desde execution aplicando los cambios', function (): void {
    expect($this->artisan('logistics:tracking:reconcile-from-execution', ['--force' => true])->run())->toBe(0);
});

it('reproyecta desde execution acotando a un envío concreto', function (): void {
    expect($this->artisan('logistics:tracking:reconcile-from-execution', [
        '--force' => true,
        '--shipment' => ['0192aaaa-bbbb-7ccc-8ddd-eeeeeeeeeeff'],
    ])->run())->toBe(0);
});
