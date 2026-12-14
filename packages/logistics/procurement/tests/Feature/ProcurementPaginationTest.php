<?php

declare(strict_types=1);

use Logistics\Procurement\Application\Command\CreatePurchaseOrder\CreatePurchaseOrder;
use Logistics\Procurement\Application\Command\RegisterSupplier\RegisterSupplier;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Paginación obligatoria del lado SQL (E-02) de los listados de Procurement: con `page`/`per_page` el
 * recorte baja a LIMIT/OFFSET y `meta.total` es el COUNT(*) real con los mismos filtros, no el tamaño de
 * página ni un conteo en memoria. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina proveedores en SQL: meta.total = COUNT(*) y la página la recorta LIMIT/OFFSET', function (): void {
    for ($i = 0; $i < 7; $i++) {
        $this->commands->dispatch(new RegisterSupplier(
            legalName: 'Proveedor Paginación '.$i,
            taxId: 'NIT-PAG-'.Uuid::generate()->value,
            country: 'BO',
            currency: 'BOB',
            defaultIncoterm: 'EXW',
            contactName: 'Contacto '.$i,
            email: "pag{$i}@dismac.test",
            phone: null,
        ));
    }

    $total = SupplierRecord::query()->count();

    $page1 = $this->getJson('/api/v1/integrations/procurement/suppliers?page=1&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', $total)
        ->assertJsonCount(5, 'data')
        ->json('data');

    expect($total)->toBeGreaterThanOrEqual(7);

    // La página 2 arranca en OFFSET 5: sus ids son disjuntos de la página 1 (no se repite ninguna fila).
    $page2Ids = collect($this->getJson('/api/v1/integrations/procurement/suppliers?page=2&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.total', $total)
        ->json('data'))->pluck('id');
    $page1Ids = collect($page1)->pluck('id');

    expect($page1Ids->intersect($page2Ids))->toBeEmpty();
});

it('pagina órdenes de compra en SQL filtradas por proveedor (total exacto por el filtro)', function (): void {
    $taxId = 'NIT-POPAG-'.Uuid::generate()->value;
    $this->commands->dispatch(new RegisterSupplier(
        legalName: 'Proveedor OC Paginación',
        taxId: $taxId,
        country: 'BO',
        currency: 'BOB',
        defaultIncoterm: 'EXW',
        contactName: 'Compras',
        email: 'oc-pag@dismac.test',
        phone: null,
    ));
    /** @var SupplierRecord $supplier */
    $supplier = SupplierRecord::query()->where('tax_id', $taxId)->firstOrFail();
    $supplierId = (string) $supplier->getKey();

    for ($i = 0; $i < 7; $i++) {
        $this->commands->dispatch(new CreatePurchaseOrder(
            supplierId: $supplierId,
            currency: 'BOB',
            incoterm: 'EXW',
            lines: [['sku' => 'SKU-PAG-'.$i, 'quantity' => 1, 'unit_cost_cents' => 1000]],
        ));
    }

    expect(PurchaseOrderRecord::query()->where('supplier_id', $supplierId)->count())->toBe(7);

    // Filtrado por proveedor: el COUNT(*) con el mismo filtro es exactamente 7, y la página 2 trae 2.
    $this->getJson("/api/v1/integrations/procurement/purchase-orders?supplier_id={$supplierId}&page=2&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.total', 7)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.next_page', null)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonCount(2, 'data');
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    $this->commands->dispatch(new RegisterSupplier(
        legalName: 'Proveedor Sin Paginar',
        taxId: 'NIT-NOPAG-'.Uuid::generate()->value,
        country: 'BO',
        currency: 'BOB',
        defaultIncoterm: 'EXW',
        contactName: 'Contacto',
        email: 'nopag@dismac.test',
        phone: null,
    ));

    $this->getJson('/api/v1/integrations/procurement/suppliers')
        ->assertOk()
        ->assertJsonMissingPath('meta');
});
