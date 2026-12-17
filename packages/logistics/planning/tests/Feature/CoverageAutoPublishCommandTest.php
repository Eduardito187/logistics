<?php

declare(strict_types=1);

/**
 * Cobertura del comando de auto-publicación de planes (Patrón 4 del brief). Apagado por defecto: el comando
 * informa y no publica nada (camino deshabilitado). Con --force resuelve la fecha (opción o mañana en
 * America/La_Paz) y los umbrales desde config, y corre el publisher sobre la base vacía (evaluados 0).
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('no publica nada cuando la auto-publicación está deshabilitada', function (): void {
    expect($this->artisan('logistics:planning:auto-publish')->run())->toBe(0);
});

it('corre la evaluación cuando se fuerza, con fecha explícita', function (): void {
    expect($this->artisan('logistics:planning:auto-publish', [
        '--force' => true,
        '--date' => '2026-11-10',
    ])->run())->toBe(0);
});

it('corre la evaluación forzada con la fecha por defecto (mañana)', function (): void {
    expect($this->artisan('logistics:planning:auto-publish', ['--force' => true])->run())->toBe(0);
});

it('falla con una fecha inválida', function (): void {
    expect($this->artisan('logistics:planning:auto-publish', [
        '--force' => true,
        '--date' => 'no-es-fecha',
    ])->run())->toBe(1);
});
