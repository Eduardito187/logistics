<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Replenishment\Database\Factories\ReorderRuleFactory;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Punto de reorden por PRONÓSTICO (Track C / C2) de punta a punta: siembra salidas reales ('picked') en
 * inventory, corre la auto-reposición con el forecast ENCENDIDO y verifica que el borrador refleja la
 * cantidad derivada de la demanda estimada (no el umbral estático). Verifica también que, APAGADO, el
 * comportamiento es idéntico al actual. Requiere PostgreSQL (SQL real de date_trunc y agregación).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }
});

const FC_SKU = 'DIS-FORECAST-1';
const FC_COMMAND = 'logistics:replenishment:auto-reorder';
const FC_DEST = 'destination_node_id';

/** Siembra un lote con `$available` disponible (llena todas las NOT NULL de inventory_lots). */
function seedForecastLot(string $warehouseId, string $sku, int $available): void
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

/** Siembra `$days` días consecutivos de salida 'picked' de `$qty` unidades, terminando HOY, en el almacén/sku. */
function seedForecastOutflow(string $warehouseId, string $sku, int $days, int $qty): void
{
    for ($i = 0; $i < $days; $i++) {
        $at = now()->subDays($i)->format('Y-m-d H:i:s');
        DB::table('inventory_movements')->insert([
            'id' => Uuid::generate()->value,
            'lot_id' => Uuid::generate()->value,
            'warehouse_id' => $warehouseId,
            'sku' => $sku,
            'fulfillment_mode' => 'owned',
            'movement_type' => 'picked',
            'quantity' => $qty,
            'occurred_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}

it('deriva la cantidad del pronóstico cuando el forecast está encendido y hay confianza alta', function (): void {
    $node = Uuid::generate()->value;
    $origin = Uuid::generate()->value;

    // Umbral estático (10/40) que el forecast debe SUPERAR: 10 días de salida 5/día → demanda ≈ 5.
    ReorderRuleFactory::new()->create([
        'sku' => FC_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => $origin,
    ]);
    seedForecastLot($node, FC_SKU, 3);
    // Ventana de 10 días cubierta por 10 días contiguos de salida 5 → el suavizado da exactamente 5/día.
    seedForecastOutflow($node, FC_SKU, 10, 5);

    // Forecast ON con lead 7 / review 7: punto = ceil(5·7) = 35, objetivo = ceil(5·14) = 70.
    config()->set('replenishment.forecast.enabled', true);
    config()->set('replenishment.forecast.lead_time_days', 7);
    config()->set('replenishment.forecast.review_days', 7);
    config()->set('replenishment.forecast.window_days', 10);

    $this->artisan(FC_COMMAND, ['--force' => true])->assertSuccessful();

    $draft = SupplyOrderRecord::query()
        ->where(FC_DEST, $node)
        ->where('status', 'draft')
        ->first();

    // Disponible 3 ≤ punto dinámico 35 → repone hasta 70: cantidad = 70 − 3 = 67 (no el estático 40 − 3 = 37).
    expect($draft)->not->toBeNull()
        ->and($draft->lines[0]['sku'])->toBe(FC_SKU)
        ->and($draft->lines[0]['quantity'])->toBe(67);
});

it('con el forecast apagado usa el umbral estático (comportamiento idéntico al actual)', function (): void {
    $node = Uuid::generate()->value;

    ReorderRuleFactory::new()->create([
        'sku' => FC_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => Uuid::generate()->value,
    ]);
    seedForecastLot($node, FC_SKU, 3);
    seedForecastOutflow($node, FC_SKU, 10, 5);

    // Forecast OFF (default): se ignora la demanda y manda la regla estática → cantidad = 40 − 3 = 37.
    config()->set('replenishment.forecast.enabled', false);

    $this->artisan(FC_COMMAND, ['--force' => true])->assertSuccessful();

    $draft = SupplyOrderRecord::query()
        ->where(FC_DEST, $node)
        ->where('status', 'draft')
        ->first();

    expect($draft)->not->toBeNull()
        ->and($draft->lines[0]['quantity'])->toBe(37);
});

it('cae al umbral estático cuando el pronóstico es de baja confianza (pocos días de salida)', function (): void {
    $node = Uuid::generate()->value;

    ReorderRuleFactory::new()->create([
        'sku' => FC_SKU,
        'node_id' => $node,
        'reorder_point' => 10,
        'reorder_up_to' => 40,
        'origin_node_id' => Uuid::generate()->value,
    ]);
    seedForecastLot($node, FC_SKU, 3);
    // Solo 2 días con salida → confianza baja → el comando usa la regla estática pese al forecast ON.
    seedForecastOutflow($node, FC_SKU, 2, 5);

    config()->set('replenishment.forecast.enabled', true);

    $this->artisan(FC_COMMAND, ['--force' => true])->assertSuccessful();

    $draft = SupplyOrderRecord::query()
        ->where(FC_DEST, $node)
        ->where('status', 'draft')
        ->first();

    expect($draft)->not->toBeNull()
        ->and($draft->lines[0]['quantity'])->toBe(37);
});
