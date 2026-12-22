<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Outbox\Infrastructure\Persistence\Eloquent\OutboxMessageRecord;

/**
 * Watchdog de self-healing del outbox (B5). Verifica que:
 *  (a) un mensaje in-flight con el lease vencido + auto_redrive ON vuelve a ser despachable (YA);
 *  (b) con auto_redrive OFF el comando SOLO detecta (exit != 0) y no remedia nada;
 *  (c) los estados terminales (dispatched / dead_lettered) NUNCA se tocan;
 *  (d) un in-flight con el lease VIGENTE (available_at futuro) no se toca.
 *
 * Corre solo contra PostgreSQL (logistics_test) por el FOR UPDATE SKIP LOCKED del redrive.
 */
const WATCHDOG_PG_REASON = 'Requiere PostgreSQL (logistics_test).';

beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        $this->markTestSkipped(WATCHDOG_PG_REASON);
    }
});

it('(a) re-disponibiliza un mensaje in-flight con lease vencido cuando auto_redrive está ON', function (): void {
    // Un worker lo leaseó (available_at corrido) y murió hace 2 h: sigue pending, sin despachar.
    $record = OutboxMessageRecord::factory()->create([
        'status' => OutboxStatus::Pending->value,
        'available_at' => now()->subHours(2),
        'dispatched_at' => null,
    ]);

    $this->artisan('logistics:outbox:watchdog', ['--stuck-seconds' => 900, '--redrive' => true])
        ->assertExitCode(0);

    $fresh = OutboxMessageRecord::query()->findOrFail($record->id);
    // Vuelve a ser despachable YA: available_at saltó del pasado lejano a ~ahora.
    expect($fresh->available_at->gt(now()->subMinutes(5)))->toBeTrue()
        ->and($fresh->status)->toBe(OutboxStatus::Pending->value)
        ->and($fresh->dispatched_at)->toBeNull();
});

it('(a-bis) preserva attempts/status al re-disponibilizar un failed atascado (respeta el backoff)', function (): void {
    $record = OutboxMessageRecord::factory()->failed()->create([
        'attempts' => 3,
        'available_at' => now()->subHours(2),
    ]);

    $this->artisan('logistics:outbox:watchdog', ['--stuck-seconds' => 900, '--redrive' => true])
        ->assertExitCode(0);

    $fresh = OutboxMessageRecord::query()->findOrFail($record->id);
    // No reinicia el contador ni cambia el estado: solo re-disponibiliza.
    expect($fresh->attempts)->toBe(3)
        ->and($fresh->status)->toBe(OutboxStatus::Failed->value)
        ->and($fresh->available_at->gt(now()->subMinutes(5)))->toBeTrue();
});

it('(b) con auto_redrive OFF solo detecta y alarma (exit != 0), sin tocar nada', function (): void {
    config()->set('logistics-outbox.watchdog.auto_redrive', false);

    $record = OutboxMessageRecord::factory()->create([
        'status' => OutboxStatus::Pending->value,
        'available_at' => now()->subHours(2),
        'dispatched_at' => null,
    ]);

    // Sin --redrive y con el flag en false: alarma (FAILURE) pero no remedia.
    $this->artisan('logistics:outbox:watchdog', ['--stuck-seconds' => 900])
        ->assertExitCode(1);

    $fresh = OutboxMessageRecord::query()->findOrFail($record->id);
    // available_at sigue en el pasado lejano: no se re-disponibilizó.
    expect($fresh->available_at->lt(now()->subMinutes(5)))->toBeTrue();
});

it('(c) NUNCA toca estados terminales (dispatched / dead_lettered), aunque estén viejos', function (): void {
    $dispatched = OutboxMessageRecord::factory()->dispatched()->create([
        'available_at' => now()->subHours(2),
    ]);
    $deadLettered = OutboxMessageRecord::factory()->deadLettered()->create([
        'available_at' => now()->subHours(2),
    ]);

    // No hay atascados reales → exit 0 y nada cambia.
    $this->artisan('logistics:outbox:watchdog', ['--stuck-seconds' => 900, '--redrive' => true])
        ->assertExitCode(0);

    $freshDispatched = OutboxMessageRecord::query()->findOrFail($dispatched->id);
    $freshDead = OutboxMessageRecord::query()->findOrFail($deadLettered->id);

    expect($freshDispatched->status)->toBe(OutboxStatus::Dispatched->value)
        ->and($freshDispatched->available_at->lt(now()->subMinutes(5)))->toBeTrue()
        ->and($freshDead->status)->toBe(OutboxStatus::DeadLettered->value)
        ->and($freshDead->available_at->lt(now()->subMinutes(5)))->toBeTrue();
});

it('(d) no toca un in-flight con el lease VIGENTE (available_at en el futuro)', function (): void {
    $record = OutboxMessageRecord::factory()->create([
        'status' => OutboxStatus::Pending->value,
        'available_at' => now()->addMinutes(30), // lease vigente: realmente en vuelo
        'dispatched_at' => null,
    ]);

    // No está vencido → no es candidato → exit 0 y available_at intacto.
    $this->artisan('logistics:outbox:watchdog', ['--stuck-seconds' => 900, '--redrive' => true])
        ->assertExitCode(0);

    $fresh = OutboxMessageRecord::query()->findOrFail($record->id);
    expect($fresh->available_at->gt(now()->addMinutes(20)))->toBeTrue();
});
