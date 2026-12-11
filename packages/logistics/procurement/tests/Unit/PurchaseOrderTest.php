<?php

declare(strict_types=1);

use Logistics\Procurement\Domain\Event\ImportGoodsReceived;
use Logistics\Procurement\Domain\Event\PurchaseOrderApproved;
use Logistics\Procurement\Domain\Event\PurchaseOrderCancelled;
use Logistics\Procurement\Domain\Event\PurchaseOrderClosed;
use Logistics\Procurement\Domain\Event\PurchaseOrderCreated;
use Logistics\Procurement\Domain\Event\PurchaseOrderReceived;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Procurement\Domain\ValueObject\PoLine;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderStatus;
use Logistics\Procurement\Domain\ValueObject\SupplierId;

const POTEST_SUPPLIER_ID = '01935000-0000-7000-8000-00000000aaaa';

/**
 * @param list<PoLine> $lines
 */
function procurementPurchaseOrder(array $lines): PurchaseOrder
{
    return PurchaseOrder::create(
        PurchaseOrderId::generate(),
        SupplierId::generate(),
        'PO-000123',
        'BOB',
        'EXW',
        $lines,
    );
}

it('crea una orden en borrador y graba el evento', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('DIS-WASH-900', 10, 123450)]);

    expect($po->status())->toBe(PurchaseOrderStatus::Draft)
        ->and($po->number())->toBe('PO-000123');

    $events = $po->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PurchaseOrderCreated::class);
});

it('aprueba solo desde borrador', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 5, 100)]);
    $po->releaseEvents();

    $po->approve();
    expect($po->status())->toBe(PurchaseOrderStatus::Approved);

    $events = $po->releaseEvents();
    expect($events[0])->toBeInstanceOf(PurchaseOrderApproved::class);

    // No se puede volver a aprobar.
    expect(fn () => $po->approve())->toThrow(ProcurementException::class);
});

it('rechaza editar líneas fuera de borrador', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 5, 100)]);
    $po->approve();

    expect(fn () => $po->setLines([PoLine::of('SKU-2', 1, 1)]))
        ->toThrow(ProcurementException::class, 'borrador');
});

it('recibe parcialmente y marca partially_received', function (): void {
    $po = procurementPurchaseOrder([
        PoLine::of('SKU-1', 10, 100),
        PoLine::of('SKU-2', 4, 200),
    ]);
    $po->approve();
    $po->releaseEvents();

    $po->receive(POTEST_SUPPLIER_ID, [
        ['sku' => 'SKU-1', 'accepted' => 6],
    ]);

    expect($po->status())->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($po->lines()[0]->receivedQuantity)->toBe(6)
        ->and($po->lines()[0]->outstanding())->toBe(4);
});

it('una OC de IMPORTACIÓN emite ImportGoodsReceived (NO crea stock) en vez de PurchaseOrderReceived', function (): void {
    $po = PurchaseOrder::create(
        PurchaseOrderId::generate(),
        SupplierId::generate(),
        'PO-IMP-001',
        'USD',
        'FOB',
        [PoLine::of('DIS-TV-55', 10, 123450)],
        true, // isImport
    );
    $po->approve();
    $po->releaseEvents();

    $po->receive(POTEST_SUPPLIER_ID, [['sku' => 'DIS-TV-55', 'accepted' => 10]]);

    $events = $po->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ImportGoodsReceived::class)
        ->and($events[0])->not->toBeInstanceOf(PurchaseOrderReceived::class);

    /** @var ImportGoodsReceived $event */
    $event = $events[0];
    expect($event->eventName())->toBe('procurement.import_goods_received')
        ->and($event->payload()['purchase_order_id'])->toBe($po->id()->toString())
        ->and($event->payload()['number'])->toBe('PO-IMP-001')
        ->and($event->payload()['lines'][0]['accepted'])->toBe(10);
});

it('una OC NACIONAL sigue emitiendo PurchaseOrderReceived (stock directo)', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 10, 100)]);
    $po->approve();
    $po->releaseEvents();

    $po->receive(POTEST_SUPPLIER_ID, [['sku' => 'SKU-1', 'accepted' => 10]]);

    expect($po->isImport())->toBeFalse()
        ->and($po->releaseEvents()[0])->toBeInstanceOf(PurchaseOrderReceived::class);
});

it('recibe todo y marca received', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 10, 100)]);
    $po->approve();
    $po->releaseEvents();

    $po->receive(POTEST_SUPPLIER_ID, [
        ['sku' => 'SKU-1', 'accepted' => 10],
    ]);

    expect($po->status())->toBe(PurchaseOrderStatus::Received);
});

it('rechaza recibir por encima de la cantidad ordenada', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 5, 100)]);
    $po->approve();
    $po->releaseEvents();

    expect(fn () => $po->receive(POTEST_SUPPLIER_ID, [
        ['sku' => 'SKU-1', 'accepted' => 6],
    ]))->toThrow(ProcurementException::class, 'supera');
});

it('el evento PurchaseOrderReceived cumple el contrato PIN exacto', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('DIS-WASH-900', 10, 123450)]);
    $po->approve();
    $po->releaseEvents();

    $warehouse = POTEST_SUPPLIER_ID;
    $po->receive($warehouse, [
        ['sku' => 'DIS-WASH-900', 'accepted' => 10],
    ]);

    $events = $po->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PurchaseOrderReceived::class)
        ->and($events[0]->eventName())->toBe('procurement.purchase_order_received');

    $payload = $events[0]->payload();
    expect($payload['number'])->toBe('PO-000123')
        ->and($payload['warehouse_id'])->toBe($warehouse)
        ->and($payload['fulfillment_mode'])->toBe('owned')
        ->and($payload['owner_party_id'])->toBeNull()
        ->and($payload['currency'])->toBe('BOB')
        ->and($payload['goods_receipt_ref'])->toBe('PO-000123')
        ->and($payload['lines'])->toBe([
            ['sku' => 'DIS-WASH-900', 'accepted' => 10, 'unit_cost_cents' => 123450, 'expires_at' => null],
        ]);
});

it('cierra una orden recibida', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 10, 100)]);
    $po->approve();
    $po->receive(POTEST_SUPPLIER_ID, [['sku' => 'SKU-1', 'accepted' => 10]]);
    $po->releaseEvents();

    $po->close();
    expect($po->status())->toBe(PurchaseOrderStatus::Closed)
        ->and($po->releaseEvents()[0])->toBeInstanceOf(PurchaseOrderClosed::class);
});

it('cancela una orden aprobada sin recepción', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 10, 100)]);
    $po->approve();
    $po->releaseEvents();

    $po->cancel();
    expect($po->status())->toBe(PurchaseOrderStatus::Cancelled)
        ->and($po->releaseEvents()[0])->toBeInstanceOf(PurchaseOrderCancelled::class);
});

it('rechaza cancelar una orden que ya tuvo recepción', function (): void {
    $po = procurementPurchaseOrder([PoLine::of('SKU-1', 10, 100)]);
    $po->approve();
    $po->receive(POTEST_SUPPLIER_ID, [['sku' => 'SKU-1', 'accepted' => 3]]);
    $po->releaseEvents();

    expect(fn () => $po->cancel())->toThrow(ProcurementException::class, 'aprobada');
});
