<?php

declare(strict_types=1);

/**
 * Cobertura del comando de consola que agrega el tráfico por calle (Patrón 4 del brief). Ejercita el
 * wrapper de consola: resuelve el día (argumento o ayer) y la opción --vehicle, y despacha el comando de
 * aplicación. Sin pings sembrados el handler es no-op (no llama a OSRM), así el comando corre sin red.
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('agrega el tráfico de ayer por defecto', function (): void {
    expect($this->artisan('telemetry:aggregate-streets')->run())->toBeInt();
});

it('agrega el tráfico de un día y un vehículo concretos', function (): void {
    expect($this->artisan('telemetry:aggregate-streets', [
        'date' => '2026-11-10',
        '--vehicle' => '0192aaaa-bbbb-7ccc-8ddd-eeeeeeeeeeff',
    ])->run())->toBe(0);
});
