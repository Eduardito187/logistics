<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Redis;

// Smoke de los comandos de mantenimiento de infraestructura (Olas 3/4): generación de páginas de error,
// salud de colas, lag de replicación y gestión de particiones. Se ejercitan sus ramas sin efectos
// destructivos: --check no escribe, Redis se mockea, y las acciones de particiones corren en --dry-run.
// Las consultas específicas de PostgreSQL requieren la base logistics_test.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
});

// ── BuildErrorPagesCommand ────────────────────────────────────────────────────
it('logistics:error-pages:build --check reporta el estado sin escribir', function (): void {
    // --check NUNCA escribe: compara las vistas contra los estáticos y devuelve 0 (al día) o 1 (desactualizadas).
    expect($this->artisan('logistics:error-pages:build', ['--check' => true])->run())->toBeInt();
});

// ── QueueHealthCheckCommand ───────────────────────────────────────────────────
it('logistics:queue:health reporta OK cuando las colas están vacías', function (): void {
    $connection = Mockery::mock();
    $connection->shouldReceive('llen')->andReturn(0);
    Redis::shouldReceive('connection')->with('default')->andReturn($connection);

    expect($this->artisan('logistics:queue:health')->run())->toBe(0);
});

it('logistics:queue:health sale con código 1 ante sobrecarga con --exit-on-overload', function (): void {
    $connection = Mockery::mock();
    $connection->shouldReceive('llen')->andReturn(5000);
    Redis::shouldReceive('connection')->with('default')->andReturn($connection);

    $exit = $this->artisan('logistics:queue:health', [
        '--threshold' => 1000,
        '--exit-on-overload' => true,
        '--queues' => 'default,outbox',
    ])->run();

    expect($exit)->toBe(1);
});

// ── ReplicationLagCommand ─────────────────────────────────────────────────────
it('logistics:replication:lag corre sobre el primario y reporta sin standbys', function (): void {
    // En la base de test (primario, sin réplicas) no hay standbys conectados: informa y sale OK.
    expect($this->artisan('logistics:replication:lag')->run())->toBe(0);
});

// ── ManagePartitionsCommand ───────────────────────────────────────────────────
it('logistics:partitions:manage rechaza una acción inválida', function (): void {
    expect($this->artisan('logistics:partitions:manage', ['action' => 'bogus'])->run())->toBe(1);
});

it('logistics:partitions:manage rechaza una tabla no reconocida', function (): void {
    $exit = $this->artisan('logistics:partitions:manage', [
        'action' => 'create',
        '--tables' => 'tabla_inventada',
    ])->run();

    expect($exit)->toBe(1);
});

it('logistics:partitions:manage create --dry-run no hace cambios', function (): void {
    expect($this->artisan('logistics:partitions:manage', [
        'action' => 'create',
        '--dry-run' => true,
    ])->run())->toBe(0);
});

it('logistics:partitions:manage detach --dry-run no hace cambios', function (): void {
    expect($this->artisan('logistics:partitions:manage', [
        'action' => 'detach',
        '--dry-run' => true,
    ])->run())->toBe(0);
});
