<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Replenishment\Database\Factories\ReorderRuleFactory;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del comando de auto-reposición por umbral (B3, `logistics:replenishment:auto-reorder`): siembra
 * una regla de punto de reorden y stock en inventory, y verifica que genera un borrador de reposición cuando
 * el disponible (ATP) cae al umbral y NO lo genera cuando hay stock de sobra. Requiere PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }
});

/** Valores únicos de prueba para no chocar con literales/datos de otras pruebas. */
const AR_SKU = 'DIS-AUTOREORDER-1';
const AR_COMMAND = 'logistics:replenishment:auto-reorder';
const AR_DEST = 'destination_node_id';

/**
 * Siembra un lote de inventario con `$available` disponible en el almacén dado (llena todas las NOT NULL).
 */
function seedAutoReorderLot(string $warehouseId, string $sku, int $available): void
{
    $now = now()->format('Y-m-d H:i:sP');
    DB::table('inventory_lots')->insert([
        'id' => Uuid::generate()->value,
        'warehouse_id' => $warehouseId,
        'sku' => $sku,
        'fulfillment_mode' => 'owned',
        'available_quantity' => $available,
        'reserved_quantity' => 0,
        'unit_cost_cents' => 0,
        'currency' => 'BOB',
        'received_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
}

it('genera un borrador de reposición cuando el disponible cae al punto de reorden', function (): void {
    $node = Uuid::generate()->value;
    $origin = Uuid::generate()->value;
    ReorderRuleFactory::new()->create([
        'sku' => AR_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => $origin,
    ]);
    seedAutoReorderLot($node, AR_SKU, 3);

    $this->artisan(AR_COMMAND, ['--force' => true])->assertSuccessful();

    $draft = SupplyOrderRecord::query()
        ->where(AR_DEST, $node)
        ->where('status', 'draft')
        ->first();

    expect($draft)->not->toBeNull()
        ->and($draft->origin_node_id)->toBe($origin)
        ->and($draft->lines[0]['sku'])->toBe(AR_SKU)
        ->and($draft->lines[0]['quantity'])->toBe(37);
});

it('no genera nada cuando el disponible está por encima del umbral', function (): void {
    $node = Uuid::generate()->value;
    ReorderRuleFactory::new()->create([
        'sku' => AR_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => Uuid::generate()->value,
    ]);
    seedAutoReorderLot($node, AR_SKU, 50);

    $this->artisan(AR_COMMAND, ['--force' => true])->assertSuccessful();

    expect(SupplyOrderRecord::query()->where(AR_DEST, $node)->count())->toBe(0);
});

it('es idempotente: no duplica el borrador del mismo SKU el mismo día', function (): void {
    $node = Uuid::generate()->value;
    ReorderRuleFactory::new()->create([
        'sku' => AR_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => Uuid::generate()->value,
    ]);
    seedAutoReorderLot($node, AR_SKU, 3);

    $this->artisan(AR_COMMAND, ['--force' => true])->assertSuccessful();
    $this->artisan(AR_COMMAND, ['--force' => true])->assertSuccessful();

    expect(SupplyOrderRecord::query()->where(AR_DEST, $node)->where('status', 'draft')->count())->toBe(1);
});

it('en dry-run no crea ningún borrador', function (): void {
    $node = Uuid::generate()->value;
    ReorderRuleFactory::new()->create([
        'sku' => AR_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => Uuid::generate()->value,
    ]);
    seedAutoReorderLot($node, AR_SKU, 3);

    $this->artisan(AR_COMMAND)->assertSuccessful();

    expect(SupplyOrderRecord::query()->where(AR_DEST, $node)->count())->toBe(0);
});
