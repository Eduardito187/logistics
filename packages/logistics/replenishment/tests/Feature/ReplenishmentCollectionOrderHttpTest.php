<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los controllers HTTP de recojo multi-origen por sus rutas reales (puerta `integrations`). Se
 * omite el middleware de puerta para ejercitar el contrato de los controllers, la cadena CQRS + repositorio
 * Eloquent y el outbox. Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    $this->withoutMiddleware();
    $this->hub = Uuid::generate()->value;
    $this->origins = [Uuid::generate()->value, Uuid::generate()->value];
    $this->vehicle = Uuid::generate()->value;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Crea una orden de recojo por el endpoint y devuelve su id leyéndolo del listado filtrado por hub.
 */
function createCollectionOrderHttp(object $test, string $hub, array $origins): string
{
    $test->postJson('/api/v1/integrations/replenishment/collection-orders', [
        'consolidation_node_id' => $hub,
        'pickups' => [
            ['node_id' => $origins[0], 'lat' => -17.78, 'lng' => -63.18],
            ['node_id' => $origins[1]],
        ],
    ])->assertStatus(202)->assertJsonPath('data.accepted', true);

    return $test->getJson('/api/v1/integrations/replenishment/collection-orders?'.http_build_query([
        'consolidation_node_id' => $hub,
    ]))->assertOk()->json('data.0.id');
}

it('crea, lista y consulta una orden de recojo', function (): void {
    $id = createCollectionOrderHttp($this, $this->hub, $this->origins);

    $this->getJson("/api/v1/integrations/replenishment/collection-orders/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.consolidation_node_id', $this->hub)
        ->assertJsonCount(2, 'data.pickups')
        ->assertJsonPath('data.pickups.0.lat', -17.78);
});

it('despacha y completa una orden de recojo por los endpoints', function (): void {
    $id = createCollectionOrderHttp($this, $this->hub, $this->origins);

    $this->postJson("/api/v1/integrations/replenishment/collection-orders/{$id}/dispatch", [
        'vehicle_id' => $this->vehicle,
        'date' => '2026-12-20',
    ])->assertStatus(202);

    $this->postJson("/api/v1/integrations/replenishment/collection-orders/{$id}/complete")->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/collection-orders/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.vehicle_id', $this->vehicle);
});

it('publica el evento PIN al despachar (outbox)', function (): void {
    $id = createCollectionOrderHttp($this, $this->hub, $this->origins);

    $this->postJson("/api/v1/integrations/replenishment/collection-orders/{$id}/dispatch", [
        'vehicle_id' => $this->vehicle,
        'date' => '2026-12-20',
    ])->assertStatus(202);

    expect(DB::table('outbox_messages')
        ->where('event_name', 'replenishment.collection_order_dispatched')
        ->where('aggregate_id', $id)
        ->exists())->toBeTrue();
});

it('reemplaza los puntos de recojo en borrador', function (): void {
    $id = createCollectionOrderHttp($this, $this->hub, $this->origins);

    $this->putJson("/api/v1/integrations/replenishment/collection-orders/{$id}/pickups", [
        'pickups' => [['node_id' => Uuid::generate()->value]],
    ])->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/collection-orders/{$id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.pickups');
});

it('anula una orden de recojo con un motivo', function (): void {
    $id = createCollectionOrderHttp($this, $this->hub, $this->origins);

    $this->postJson("/api/v1/integrations/replenishment/collection-orders/{$id}/cancel", [
        'reason' => 'Cliente canceló',
    ])->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/collection-orders/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('devuelve 404 para una orden de recojo inexistente', function (): void {
    $this->getJson('/api/v1/integrations/replenishment/collection-orders/'.Uuid::generate()->value)
        ->assertStatus(404)
        ->assertJsonPath('code', 'not_found');
});

it('valida la entrada al crear (422 sin puntos)', function (): void {
    $this->postJson('/api/v1/integrations/replenishment/collection-orders', [
        'consolidation_node_id' => $this->hub,
        'pickups' => [],
    ])->assertStatus(422);
});

it('traduce una regla de negocio violada a 422 (completar sin despachar)', function (): void {
    $id = createCollectionOrderHttp($this, $this->hub, $this->origins);

    $this->postJson("/api/v1/integrations/replenishment/collection-orders/{$id}/complete")
        ->assertStatus(422)
        ->assertJsonPath('code', 'domain_rule_violation');
});
