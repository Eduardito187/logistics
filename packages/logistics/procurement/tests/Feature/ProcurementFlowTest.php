<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Procurement\Application\Command\ApprovePurchaseOrder\ApprovePurchaseOrder;
use Logistics\Procurement\Application\Command\CreatePurchaseOrder\CreatePurchaseOrder;
use Logistics\Procurement\Application\Command\ReceivePurchaseOrder\ReceivePurchaseOrder;
use Logistics\Procurement\Application\Command\RegisterSupplier\RegisterSupplier;
use Logistics\Procurement\Application\Command\SuspendSupplier\SuspendSupplier;
use Logistics\Procurement\Application\Query\GetPurchaseOrder\GetPurchaseOrder;
use Logistics\Procurement\Application\Query\ListPurchaseOrders\ListPurchaseOrders;
use Logistics\Procurement\Application\Query\ListSuppliers\ListSuppliers;
use Logistics\Procurement\Application\ReadModel\PurchaseOrderView;
use Logistics\Procurement\Application\ReadModel\SupplierView;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Stack completo del contexto Procurement contra logistics_test: command → handler → repositorio +
 * outbox, y las consultas CQRS. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->commands = app(CommandBus::class);
    $this->queries = app(QueryBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function procurementRegisterSupplierViaBus(CommandBus $bus, string $taxId = 'NIT-7100001'): string
{
    $bus->dispatch(new RegisterSupplier(
        legalName: 'Industrias Metalúrgicas del Sur S.A.',
        taxId: $taxId,
        country: 'BO',
        currency: 'BOB',
        defaultIncoterm: 'EXW',
        contactName: 'Ricardo Montaño',
        email: 'compras@imetalsur.bo',
        phone: '70022001',
    ));

    /** @var SupplierRecord $record */
    $record = SupplierRecord::query()->where('tax_id', $taxId)->firstOrFail();

    return (string) $record->getKey();
}

it('registra un proveedor y encola el evento en el outbox', function (): void {
    $id = procurementRegisterSupplierViaBus($this->commands);

    $this->assertDatabaseHas('procurement_suppliers', [
        'id' => $id,
        'tax_id' => 'NIT-7100001',
        'status' => 'active',
    ]);

    expect(DB::table('outbox_messages')->where('event_name', 'procurement.supplier_registered')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('crea, aprueba y recibe una orden de compra de punta a punta', function (): void {
    $supplierId = procurementRegisterSupplierViaBus($this->commands, 'NIT-7100010');

    $this->commands->dispatch(new CreatePurchaseOrder(
        supplierId: $supplierId,
        currency: 'BOB',
        incoterm: 'EXW',
        lines: [
            ['sku' => 'DIS-WASH-900', 'quantity' => 10, 'unit_cost_cents' => 123450],
            ['sku' => 'DIS-FRIDGE-350', 'quantity' => 6, 'unit_cost_cents' => 289900],
        ],
    ));

    /** @var PurchaseOrderRecord $record */
    $record = PurchaseOrderRecord::query()->where('supplier_id', $supplierId)->orderByDesc('number')->firstOrFail();
    $poId = (string) $record->getKey();

    expect($record->number)->toStartWith('PO-');

    $this->commands->dispatch(new ApprovePurchaseOrder($poId));

    $this->commands->dispatch(new ReceivePurchaseOrder(
        purchaseOrderId: $poId,
        warehouseId: '01935000-0000-7000-8000-00000000aaaa',
        lines: [['sku' => 'DIS-WASH-900', 'accepted' => 10]],
    ));

    /** @var PurchaseOrderView|null $view */
    $view = $this->queries->ask(new GetPurchaseOrder(purchaseOrderId: $poId));
    expect($view)->not->toBeNull()
        ->and($view->toArray()['status'])->toBe('partially_received');

    // El evento PIN quedó en el outbox para que inventory cree stock propio.
    expect(DB::table('outbox_messages')->where('event_name', 'procurement.purchase_order_received')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('lista órdenes con filtro por estado y proveedor', function (): void {
    $supplierId = procurementRegisterSupplierViaBus($this->commands, 'NIT-7100020');

    $this->commands->dispatch(new CreatePurchaseOrder(
        supplierId: $supplierId,
        currency: 'BOB',
        incoterm: 'EXW',
        lines: [['sku' => 'SKU-A', 'quantity' => 2, 'unit_cost_cents' => 500]],
    ));

    /** @var list<PurchaseOrderView> $drafts */
    $drafts = $this->queries->ask(new ListPurchaseOrders(status: 'draft', supplierId: $supplierId));
    expect($drafts)->not->toBeEmpty()
        ->and($drafts[0]->toArray()['supplier_id'])->toBe($supplierId);
});

it('lista proveedores con filtro por estado', function (): void {
    $activeId = procurementRegisterSupplierViaBus($this->commands, 'NIT-7100030');
    $suspendedId = procurementRegisterSupplierViaBus($this->commands, 'NIT-7100031');
    $this->commands->dispatch(new SuspendSupplier(supplierId: $suspendedId));

    /** @var list<SupplierView> $suspended */
    $suspended = $this->queries->ask(new ListSuppliers(status: 'suspended'));
    $taxIds = array_map(static fn (SupplierView $v): string => $v->taxId, $suspended);

    expect($taxIds)->toContain('NIT-7100031')
        ->and($taxIds)->not->toContain('NIT-7100030');
    expect($activeId)->not->toBe($suspendedId);
});

it('falla al operar sobre un proveedor inexistente', function (): void {
    expect(fn () => $this->commands->dispatch(new SuspendSupplier(supplierId: '01935000-0000-7000-8000-0000000fffff')))
        ->toThrow(ProcurementException::class);
});
