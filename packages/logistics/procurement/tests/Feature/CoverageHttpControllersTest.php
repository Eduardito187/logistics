<?php

declare(strict_types=1);

use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los controladores HTTP de Procurement (puerta `integrations`) que estaban en 0%: el request
 * pasa por su FormRequest (reglas de validación) y el controlador despacha el comando/consulta al bus CQRS.
 * Cada caso cubre el camino OK (2xx) y, donde hay FormRequest, el 422 con el contrato de error RFC 7807.
 * Se omite el middleware de la puerta para probar el controlador aislado. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Siembra un proveedor activo por la fábrica y devuelve su id.
 */
function coverageSeedSupplier(string $status = 'active'): string
{
    /** @var SupplierRecord $record */
    $record = SupplierRecord::factory()->create(['status' => $status]);

    return (string) $record->getKey();
}

// --- Proveedores -----------------------------------------------------------------------------------

it('registra un proveedor (POST suppliers) y devuelve 202', function (): void {
    $this->postJson('/api/v1/integrations/procurement/suppliers', [
        'legal_name' => 'Proveedor Cobertura S.A.',
        'tax_id' => 'NIT-'.Uuid::generate()->value,
        'country' => 'BO',
        'currency' => 'BOB',
        'default_incoterm' => 'EXW',
        'contact_name' => 'Compras',
        'email' => 'cobertura@dismac.test',
        'phone' => '70012003',
    ])->assertStatus(202)
        ->assertJsonPath('data.legal_name', 'Proveedor Cobertura S.A.');
});

it('rechaza un alta de proveedor sin datos obligatorios (422 RFC 7807)', function (): void {
    $this->postJson('/api/v1/integrations/procurement/suppliers', [])
        ->assertStatus(422);
});

it('devuelve un proveedor por id (GET suppliers/{id})', function (): void {
    $id = coverageSeedSupplier();

    $this->getJson("/api/v1/integrations/procurement/suppliers/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.status', 'active');
});

it('devuelve 404 para un proveedor inexistente', function (): void {
    $this->getJson('/api/v1/integrations/procurement/suppliers/'.Uuid::generate()->value)
        ->assertStatus(404)
        ->assertJsonPath('error.message', 'Supplier not found.');
});

it('actualiza un proveedor (PUT suppliers/{id}) y devuelve 202', function (): void {
    $id = coverageSeedSupplier();

    $this->putJson("/api/v1/integrations/procurement/suppliers/{$id}", [
        'legal_name' => 'Proveedor Actualizado S.A.',
        'country' => 'BO',
        'currency' => 'USD',
        'default_incoterm' => 'FOB',
        'contact_name' => 'Nuevo Contacto',
        'email' => 'nuevo@dismac.test',
        'phone' => '',
    ])->assertStatus(202)
        ->assertJsonPath('data.supplier_id', $id);

    $this->assertDatabaseHas('procurement_suppliers', [
        'id' => $id,
        'legal_name' => 'Proveedor Actualizado S.A.',
        'currency' => 'USD',
    ]);
});

it('rechaza una actualización de proveedor inválida (422)', function (): void {
    $id = coverageSeedSupplier();

    $this->putJson("/api/v1/integrations/procurement/suppliers/{$id}", [
        'legal_name' => '',
        'country' => 'BOL',
        'currency' => 'BO',
        'default_incoterm' => '',
        'contact_name' => '',
        'email' => 'no-es-email',
    ])->assertStatus(422);
});

it('suspende y reactiva un proveedor (POST suspend/activate)', function (): void {
    $id = coverageSeedSupplier();

    $this->postJson("/api/v1/integrations/procurement/suppliers/{$id}/suspend")
        ->assertStatus(202)
        ->assertJsonPath('data.supplier_id', $id);
    $this->assertDatabaseHas('procurement_suppliers', ['id' => $id, 'status' => 'suspended']);

    $this->postJson("/api/v1/integrations/procurement/suppliers/{$id}/activate")
        ->assertStatus(202)
        ->assertJsonPath('data.supplier_id', $id);
    $this->assertDatabaseHas('procurement_suppliers', ['id' => $id, 'status' => 'active']);
});

// --- Órdenes de compra -----------------------------------------------------------------------------

it('crea una orden de compra (POST purchase-orders) y devuelve 202', function (): void {
    $supplierId = coverageSeedSupplier();

    $this->postJson('/api/v1/integrations/procurement/purchase-orders', [
        'supplier_id' => $supplierId,
        'currency' => 'BOB',
        'incoterm' => 'EXW',
        'lines' => [
            ['sku' => 'DIS-COV-001', 'quantity' => 5, 'unit_cost_cents' => 12500],
        ],
    ])->assertStatus(202)
        ->assertJsonPath('data.supplier_id', $supplierId);

    $this->assertDatabaseHas('procurement_purchase_orders', ['supplier_id' => $supplierId]);
});

it('rechaza una orden de compra sin líneas (422)', function (): void {
    $supplierId = coverageSeedSupplier();

    $this->postJson('/api/v1/integrations/procurement/purchase-orders', [
        'supplier_id' => $supplierId,
        'currency' => 'BOB',
        'incoterm' => 'EXW',
        'lines' => [],
    ])->assertStatus(422);
});

it('reemplaza las líneas de una orden en borrador (PUT lines)', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();

    $this->putJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/lines", [
        'lines' => [
            ['sku' => 'DIS-NEW-1', 'quantity' => 3, 'unit_cost_cents' => 9900],
            ['sku' => 'DIS-NEW-2', 'quantity' => 1, 'unit_cost_cents' => 500],
        ],
    ])->assertStatus(202)
        ->assertJsonPath('data.purchase_order_id', $poId);
});

it('rechaza un reemplazo de líneas inválido (422)', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();

    $this->putJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/lines", [
        'lines' => [['sku' => '', 'quantity' => 0, 'unit_cost_cents' => -1]],
    ])->assertStatus(422);
});

it('devuelve una orden por id (GET purchase-orders/{id})', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();

    $this->getJson("/api/v1/integrations/procurement/purchase-orders/{$poId}")
        ->assertOk()
        ->assertJsonPath('data.id', $poId)
        ->assertJsonPath('data.status', 'draft');
});

it('devuelve 404 para una orden inexistente', function (): void {
    $this->getJson('/api/v1/integrations/procurement/purchase-orders/'.Uuid::generate()->value)
        ->assertStatus(404)
        ->assertJsonPath('error.message', 'Purchase order not found.');
});

it('aprueba una orden en borrador (POST approve)', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();

    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/approve")
        ->assertStatus(202)
        ->assertJsonPath('data.purchase_order_id', $poId);
    $this->assertDatabaseHas('procurement_purchase_orders', ['id' => $poId, 'status' => 'approved']);
});

it('cancela una orden en borrador (POST cancel)', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();

    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/cancel")
        ->assertStatus(202)
        ->assertJsonPath('data.purchase_order_id', $poId);
    $this->assertDatabaseHas('procurement_purchase_orders', ['id' => $poId, 'status' => 'cancelled']);
});

it('recibe mercadería y cierra la orden (POST receive + close)', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();
    $line = $po->lines[0];
    $sku = (string) $line['sku'];
    $quantity = (int) $line['quantity'];

    // Aprobar primero (draft → approved) para poder recibir.
    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/approve")->assertStatus(202);

    // Recepción total: la orden pasa a received.
    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/receive", [
        'warehouse_id' => Uuid::generate()->value,
        'lines' => [['sku' => $sku, 'accepted' => $quantity]],
    ])->assertStatus(202)
        ->assertJsonPath('data.purchase_order_id', $poId);
    $this->assertDatabaseHas('procurement_purchase_orders', ['id' => $poId, 'status' => 'received']);

    // Cierre (received → closed).
    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/close")
        ->assertStatus(202)
        ->assertJsonPath('data.purchase_order_id', $poId);
    $this->assertDatabaseHas('procurement_purchase_orders', ['id' => $poId, 'status' => 'closed']);
});

it('rechaza una recepción sin almacén (422)', function (): void {
    /** @var PurchaseOrderRecord $po */
    $po = PurchaseOrderRecord::factory()->create();
    $poId = (string) $po->getKey();

    $this->postJson("/api/v1/integrations/procurement/purchase-orders/{$poId}/receive", [
        'lines' => [['sku' => 'DIS-X', 'accepted' => 1]],
    ])->assertStatus(422);
});
