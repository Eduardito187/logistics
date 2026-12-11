<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocument;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntry;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntry;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Application\Query\GetBondedEntry\GetBondedEntry;
use Logistics\Customs\Application\Query\ListBondedEntries\ListBondedEntries;
use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

// Identificadores reutilizados en todo el archivo (prefijo único para no colisionar con otros tests).
const CUSTOMS_FLOW_BONDED_NODE_ID = '01935000-0000-7000-8000-0000000cb001';
const CUSTOMS_FLOW_WAREHOUSE_ID = '01935000-0000-7000-8000-0000000cb0d0';

/**
 * Stack completo del contexto Customs contra logistics_test: command → handler → repositorio + outbox, y
 * las consultas CQRS. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->commands = app(CommandBus::class);
    $this->queries = app(QueryBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function customsRegisterViaBus(CommandBus $bus): string
{
    $bus->dispatch(new RegisterBondedEntry(
        bondedNodeId: CUSTOMS_FLOW_BONDED_NODE_ID,
        destinationWarehouseId: CUSTOMS_FLOW_WAREHOUSE_ID,
        currency: 'BOB',
        deadline: '2026-12-31',
        lines: [
            ['sku' => 'DIS-WASH-900', 'quantity' => 10, 'unit_cost_cents' => 123450],
            ['sku' => 'DIS-FRIDGE-350', 'quantity' => 6, 'unit_cost_cents' => 289900],
        ],
        incoterm: 'CIF',
        documents: [['type' => 'dui', 'reference' => 'DUI-2026-114477', 'issued_at' => '2026-11-01']],
    ));

    /** @var BondedEntryRecord $record */
    $record = BondedEntryRecord::query()->orderByDesc('reference')->firstOrFail();

    return (string) $record->getKey();
}

it('registra una entrada en depósito y encola el evento en el outbox', function (): void {
    $id = customsRegisterViaBus($this->commands);

    $this->assertDatabaseHas('customs_bonded_entries', ['id' => $id, 'status' => 'in_bond']);

    expect(DB::table('outbox_messages')->where('event_name', 'customs.bonded_entry_registered')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('registra, adjunta documento y nacionaliza de punta a punta (emite el PIN)', function (): void {
    $id = customsRegisterViaBus($this->commands);

    $this->commands->dispatch(new AttachCustomsDocument(
        bondedEntryId: $id,
        type: 'poliza',
        reference: 'POL-559020',
        issuedAt: '2026-11-15',
    ));

    $this->commands->dispatch(new NationalizeBondedEntry(bondedEntryId: $id));

    /** @var BondedEntryView|null $view */
    $view = $this->queries->ask(new GetBondedEntry(bondedEntryId: $id));
    expect($view)->not->toBeNull()
        ->and($view->toArray()['status'])->toBe('nationalized')
        ->and($view->toArray()['documents'])->toHaveCount(2);

    // El evento PIN quedó en el outbox para que inventory cree stock propio.
    expect(DB::table('outbox_messages')->where('event_name', 'customs.goods_nationalized')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('lista entradas con filtro por estado y nodo', function (): void {
    $id = customsRegisterViaBus($this->commands);

    /** @var list<BondedEntryView> $inBond */
    $inBond = $this->queries->ask(new ListBondedEntries(
        status: 'in_bond',
        bondedNodeId: CUSTOMS_FLOW_BONDED_NODE_ID,
    ));

    $ids = array_map(static fn (BondedEntryView $v): string => $v->id, $inBond);
    expect($ids)->toContain($id);
});

it('es idempotente al abrir entradas por OC de importación (no duplica por purchase_order_id)', function (): void {
    $poId = '01999000-0000-7000-8000-0000000cabcd';

    $register = function () use ($poId): void {
        $this->commands->dispatch(new RegisterBondedEntry(
            bondedNodeId: CUSTOMS_FLOW_BONDED_NODE_ID,
            destinationWarehouseId: CUSTOMS_FLOW_WAREHOUSE_ID,
            currency: 'USD',
            deadline: '2027-02-08',
            lines: [['sku' => 'DIS-TV-55', 'quantity' => 10, 'unit_cost_cents' => 123450]],
            purchaseOrderNumber: 'PO-IMP-777',
            incoterm: 'FOB',
            purchaseOrderId: $poId,
        ));
    };

    $register();
    $register(); // reentrega at-least-once del evento que abre la entrada

    expect(BondedEntryRecord::query()->where('purchase_order_id', $poId)->count())->toBe(1);
});

it('nacionaliza con gastos de cabecera y guarda el landed cost como unit_cost_cents del PIN', function (): void {
    // Flete 20000 sobre una sola línea (FOB 20000): CIF 40000. Con GA/ICE/IVA por defecto 0 y sin capitalizar
    // IVA, el costo nacionalizado unitario = 40000 (contra 20000 crudo): confirma que el prorrateo llega al PIN.
    $this->commands->dispatch(new RegisterBondedEntry(
        bondedNodeId: CUSTOMS_FLOW_BONDED_NODE_ID,
        destinationWarehouseId: CUSTOMS_FLOW_WAREHOUSE_ID,
        currency: 'BOB',
        deadline: '2027-01-31',
        lines: [['sku' => 'DIS-LAND-1', 'quantity' => 1, 'unit_cost_cents' => 20000]],
        incoterm: 'CIF',
        freightCents: 20000,
    ));

    /** @var BondedEntryRecord $record */
    $record = BondedEntryRecord::query()->orderByDesc('reference')->firstOrFail();
    $id = (string) $record->getKey();

    $this->commands->dispatch(new NationalizeBondedEntry(bondedEntryId: $id));

    $message = DB::table('outbox_messages')
        ->where('event_name', 'customs.goods_nationalized')
        ->where('aggregate_id', $id)
        ->orderByDesc('created_at')
        ->first();

    expect($message)->not->toBeNull();
    /** @var array<string, mixed> $payload */
    $payload = json_decode((string) $message->payload, true);
    expect($payload['lines'][0]['unit_cost_cents'])->toBe(40000)
        ->and($payload['lines'][0]['cif_cents'])->toBe(40000);
});

it('no permite nacionalizar una entrada ya anulada', function (): void {
    $id = customsRegisterViaBus($this->commands);
    $this->commands->dispatch(new CancelBondedEntry(bondedEntryId: $id, reason: 'observada'));

    expect(fn () => $this->commands->dispatch(new NationalizeBondedEntry(bondedEntryId: $id)))
        ->toThrow(CustomsException::class);
});
