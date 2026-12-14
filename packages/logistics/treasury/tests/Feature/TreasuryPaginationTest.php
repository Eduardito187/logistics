<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Paginación obligatoria del lado SQL (E-02) del listado de sesiones de caja: con `page`/`per_page` el
 * recorte baja a LIMIT/OFFSET y `meta.total` es el COUNT(*) real con los mismos filtros. Skip sin
 * PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina sesiones de caja en SQL filtradas por actor (total exacto por el filtro)', function (): void {
    $actorId = 'actor-'.Uuid::generate()->value;

    // Una caja por (actor, jornada): se siembran 7 jornadas distintas del mismo actor.
    for ($i = 0; $i < 7; $i++) {
        CashSessionRecord::factory()->create([
            'actor_id' => $actorId,
            'session_date' => sprintf('2026-11-%02d', $i + 1),
        ]);
    }

    expect(CashSessionRecord::query()->where('actor_id', $actorId)->count())->toBe(7);

    $this->getJson("/api/v1/integrations/treasury/cash-sessions?actor_id={$actorId}&page=2&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.total', 7)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.next_page', null)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonCount(2, 'data');
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    $actorId = 'actor-'.Uuid::generate()->value;
    CashSessionRecord::factory()->create([
        'actor_id' => $actorId,
        'session_date' => '2026-11-15',
    ]);

    $this->getJson("/api/v1/integrations/treasury/cash-sessions?actor_id={$actorId}")
        ->assertOk()
        ->assertJsonMissingPath('meta')
        ->assertJsonCount(1, 'data');
});
