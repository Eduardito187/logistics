<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Cobertura de los controllers HTTP del contexto Treasury (Patrón F): las rutas reales de la puerta
 * `integrations` atraviesan controller → (FormRequest) → bus CQRS → handler/consulta → envelope JSON.
 *
 * Se omite el middleware de puerta para ejercitar solo el contrato del payload; corre contra logistics_test
 * (RefreshDatabase); se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('devuelve una sesión de caja por su id con su forma primitiva', function (): void {
    $record = CashSessionRecord::factory()->create(['actor_id' => '701']);

    $this->getJson("/api/v1/integrations/treasury/cash-sessions/{$record->getKey()}")
        ->assertOk()
        ->assertJsonPath('data.actor_id', '701')
        ->assertJsonPath('data.status', 'open');
});

it('devuelve 404 al pedir una sesión de caja inexistente', function (): void {
    $fantasma = Uuid::generate()->value;

    $this->getJson("/api/v1/integrations/treasury/cash-sessions/{$fantasma}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('concilia una sesión de caja (202) y persiste el estado conciliado', function (): void {
    $record = CashSessionRecord::factory()->create(['collected_cents' => 200000]);

    $this->postJson("/api/v1/integrations/treasury/cash-sessions/{$record->getKey()}/reconcile", [
        'declared_cents' => 199000,
        'reconciled_by' => 'office',
    ])
        ->assertStatus(202)
        ->assertJsonPath('data.accepted', true)
        ->assertJsonPath('data.cash_session_id', (string) $record->getKey());

    $fresh = CashSessionRecord::query()->whereKey($record->getKey())->first();
    expect($fresh->status)->toBe('reconciled')
        ->and($fresh->declared_cents)->toBe(199000)
        ->and($fresh->variance_cents)->toBe(-1000);
});

it('rechaza conciliar sin efectivo declarado (422 de validación)', function (): void {
    $record = CashSessionRecord::factory()->create();

    $this->postJson("/api/v1/integrations/treasury/cash-sessions/{$record->getKey()}/reconcile", [
        'reconciled_by' => 'office',
    ])->assertStatus(422);
});

it('rechaza conciliar con efectivo declarado negativo (422 de validación)', function (): void {
    $record = CashSessionRecord::factory()->create();

    $this->postJson("/api/v1/integrations/treasury/cash-sessions/{$record->getKey()}/reconcile", [
        'declared_cents' => -5,
        'reconciled_by' => 'office',
    ])->assertStatus(422);
});
