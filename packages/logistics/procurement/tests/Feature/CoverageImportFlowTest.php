<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del camino END-TO-END de una OC de IMPORTACIÓN a través del stack real (HTTP → comando →
 * handler → repositorio → mapper → outbox). El resto de los tests sólo ejercita OC nacionales; aquí el
 * `is_import=true` recorre:
 *   - CreatePurchaseOrderController leyendo `is_import` en TRUE (antes sólo se cubría el default false),
 *   - el handler y el mapper persistiendo/reconstituyendo `is_import=true`,
 *   - el camino ÚNICO de stock (I-040/I-082): al recibir, una OC de importación emite
 *     `procurement.import_goods_received` (que consume customs) y NO `procurement.purchase_order_received`.
 * Se omite el middleware de la puerta `integrations` para probar la cadena aislada. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
    $this->withoutMiddleware();
});

it('crea, aprueba y recibe una OC de importación: emite import_goods_received (no purchase_order_received)', function (): void {
    /** @var SupplierRecord $supplier */
    $supplier = SupplierRecord::factory()->create(['status' => 'active']);
    $supplierId = (string) $supplier->getKey();

    // Alta de la OC de importación por HTTP (is_import=true).
    $this->postJson('/api/v1/integrations/procurement/purchase-orders', [
        'supplier_id' => $supplierId,
        'currency' => 'USD',
        'incoterm' => 'FOB',
        'is_import' => true,
        'lines' => [
            ['sku' => 'DIS-IMP-TV-55', 'quantity' => 8, 'unit_cost_cents' => 123450],
        ],
    ])->assertStatus(202)
        ->assertJsonPath('data.supplier_id', $supplierId);

    /** @var PurchaseOrderRecord $record */
    $record = PurchaseOrderRecord::query()->where('supplier_id', $supplierId)->firstOrFail();
    $poId = (string) $record->getKey();

    // La fila persiste la marca de importación (el cast boolean del modelo + el mapper).
    expect((bool) $record->is_import)->toBeTrue();

    // Aprobar y recibir el total: el mapper reconstituye is_import=true, y al recibir la OC de
    // importación emite el hecho que customs consume (NO el PIN de inventory).
    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/approve")->assertStatus(202);

    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/receive", [
        'warehouse_id' => Uuid::generate()->value,
        'lines' => [['sku' => 'DIS-IMP-TV-55', 'accepted' => 8]],
    ])->assertStatus(202)
        ->assertJsonPath('data.purchase_order_id', $poId);

    $this->assertDatabaseHas('procurement_purchase_orders', ['id' => $poId, 'status' => 'received']);

    // En el outbox quedó el hecho de importación, y NO el PIN nacional de inventory.
    expect(DB::table('outbox_messages')->where('event_name', 'procurement.import_goods_received')->count())
        ->toBeGreaterThanOrEqual(1)
        ->and(DB::table('outbox_messages')->where('event_name', 'procurement.purchase_order_received')->count())
        ->toBe(0);
});
