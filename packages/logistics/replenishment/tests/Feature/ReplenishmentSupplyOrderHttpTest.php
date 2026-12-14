<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los controllers HTTP de abastecimiento por sus rutas reales (puerta `integrations`). Se
 * omite el middleware de puerta para ejercitar el contrato de los controllers (envelope `data`, acuse 202,
 * errores RFC 7807) y la cadena CQRS + repositorio Eloquent + outbox detrás. Corre contra logistics_test;
 * skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    $this->withoutMiddleware();
    $this->origin = Uuid::generate()->value;
    $this->destination = Uuid::generate()->value;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Crea una orden por el endpoint y devuelve su id leyéndolo del listado filtrado por origen.
 */
function createSupplyOrderHttp(object $test, string $origin, string $destination): string
{
    $test->postJson('/api/v1/integrations/replenishment/supply-orders', [
        'origin_node_id' => $origin,
        'destination_node_id' => $destination,
        'lines' => [['sku' => 'DIS-1', 'quantity' => 10]],
    ])->assertStatus(202)->assertJsonPath('data.accepted', true);

    return $test->getJson('/api/v1/integrations/replenishment/supply-orders?'.http_build_query([
        'origin_node_id' => $origin,
    ]))->assertOk()->json('data.0.id');
}

it('crea, lista y consulta una orden de abastecimiento', function (): void {
    $id = createSupplyOrderHttp($this, $this->origin, $this->destination);

    $this->getJson("/api/v1/integrations/replenishment/supply-orders/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.origin_node_id', $this->origin)
        ->assertJsonPath('data.lines.0.sku', 'DIS-1');
});

it('recorre el ciclo de vida completo por los endpoints', function (): void {
    $id = createSupplyOrderHttp($this, $this->origin, $this->destination);

    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/approve")->assertStatus(202);
    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/mark-in-transit")->assertStatus(202);
    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/mark-received")->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/supply-orders/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'received');
});

it('publica el evento PIN al aprobar (outbox)', function (): void {
    $id = createSupplyOrderHttp($this, $this->origin, $this->destination);

    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/approve")->assertStatus(202);

    expect(DB::table('outbox_messages')
        ->where('event_name', 'replenishment.supply_order_approved')
        ->where('aggregate_id', $id)
        ->exists())->toBeTrue();
});

it('reemplaza las líneas de una orden en borrador', function (): void {
    $id = createSupplyOrderHttp($this, $this->origin, $this->destination);

    $this->putJson("/api/v1/integrations/replenishment/supply-orders/{$id}/lines", [
        'lines' => [['sku' => 'DIS-2', 'quantity' => 3], ['sku' => 'DIS-3', 'quantity' => 4]],
    ])->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/supply-orders/{$id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.lines');
});

it('anula una orden con un motivo', function (): void {
    $id = createSupplyOrderHttp($this, $this->origin, $this->destination);

    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/cancel", [
        'reason' => 'Sin stock en origen',
    ])->assertStatus(202);

    $this->getJson("/api/v1/integrations/replenishment/supply-orders/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('devuelve 404 para una orden inexistente', function (): void {
    $this->getJson('/api/v1/integrations/replenishment/supply-orders/'.Uuid::generate()->value)
        ->assertStatus(404)
        ->assertJsonPath('code', 'not_found');
});

it('valida la entrada al crear (422 sin líneas)', function (): void {
    $this->postJson('/api/v1/integrations/replenishment/supply-orders', [
        'origin_node_id' => $this->origin,
        'destination_node_id' => $this->destination,
        'lines' => [],
    ])->assertStatus(422);
});

it('valida que origen y destino sean distintos (422)', function (): void {
    $this->postJson('/api/v1/integrations/replenishment/supply-orders', [
        'origin_node_id' => $this->origin,
        'destination_node_id' => $this->origin,
        'lines' => [['sku' => 'DIS-1', 'quantity' => 1]],
    ])->assertStatus(422);
});

it('traduce una regla de negocio violada a 422 RFC 7807 (aprobar dos veces)', function (): void {
    $id = createSupplyOrderHttp($this, $this->origin, $this->destination);
    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/approve")->assertStatus(202);

    $this->postJson("/api/v1/integrations/replenishment/supply-orders/{$id}/approve")
        ->assertStatus(422)
        ->assertJsonPath('code', 'domain_rule_violation')
        ->assertJsonPath('error.code', 'domain_rule_violation');
});
