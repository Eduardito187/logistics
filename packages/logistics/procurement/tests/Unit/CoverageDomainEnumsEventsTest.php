<?php

declare(strict_types=1);

use Logistics\Procurement\Domain\Event\PurchaseOrderCancelled;
use Logistics\Procurement\Domain\Event\PurchaseOrderClosed;
use Logistics\Procurement\Domain\Event\SupplierActivated;
use Logistics\Procurement\Domain\Event\SupplierUpdated;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderStatus;
use Logistics\Procurement\Domain\ValueObject\SupplierStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura pura (sin BD) de los enums de estado y de los eventos de dominio de Procurement que estaban
 * en 0%/baja cobertura. Ejercita cada `case`, sus `label()`, el parseo case-insensitive del trait
 * compartido y los getters/payload de los eventos. Es barato y determinista: no toca PostgreSQL.
 */
it('SupplierStatus enumera sus estados con etiqueta en inglés', function (): void {
    expect(SupplierStatus::cases())->toHaveCount(2)
        ->and(SupplierStatus::Active->value)->toBe('active')
        ->and(SupplierStatus::Suspended->value)->toBe('suspended')
        ->and(SupplierStatus::Active->label())->toBe('Active')
        ->and(SupplierStatus::Suspended->label())->toBe('Suspended');
});

it('SupplierStatus se parsea ignorando la caja (trait CaseInsensitiveEnum)', function (): void {
    expect(SupplierStatus::fromLoose('ACTIVE'))->toBe(SupplierStatus::Active)
        ->and(SupplierStatus::fromLoose('Suspended'))->toBe(SupplierStatus::Suspended)
        ->and(SupplierStatus::tryFromLoose('nope'))->toBeNull()
        ->and(SupplierStatus::from('active'))->toBe(SupplierStatus::Active)
        ->and(SupplierStatus::tryFrom('active'))->toBe(SupplierStatus::Active);
});

it('PurchaseOrderStatus enumera todo el ciclo de vida con etiquetas', function (): void {
    expect(PurchaseOrderStatus::cases())->toHaveCount(6);

    $labels = [
        'draft' => 'Draft',
        'approved' => 'Approved',
        'partially_received' => 'Partially received',
        'received' => 'Received',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    foreach ($labels as $value => $label) {
        $case = PurchaseOrderStatus::from($value);
        expect($case->value)->toBe($value)
            ->and($case->label())->toBe($label);
    }
});

it('PurchaseOrderStatus se parsea ignorando la caja', function (): void {
    expect(PurchaseOrderStatus::fromLoose('DRAFT'))->toBe(PurchaseOrderStatus::Draft)
        ->and(PurchaseOrderStatus::fromLoose('Partially_Received'))->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and(PurchaseOrderStatus::tryFromLoose('inexistente'))->toBeNull();
});

it('SupplierActivated expone nombre, agregado y payload vacío', function (): void {
    $id = Uuid::generate()->value;
    $event = new SupplierActivated($id);

    expect($event->eventName())->toBe('procurement.supplier_activated')
        ->and($event->aggregateId())->toBe($id)
        ->and($event->payload())->toBe([])
        ->and($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});

it('SupplierUpdated transporta los datos editables en su payload', function (): void {
    $id = Uuid::generate()->value;
    $event = new SupplierUpdated(
        aggregateId: $id,
        legalName: 'Razón Social S.A.',
        country: 'BO',
        currency: 'BOB',
        defaultIncoterm: 'EXW',
        contactName: 'Contacto',
        email: 'contacto@dismac.test',
        phone: '70011002',
    );

    expect($event->eventName())->toBe('procurement.supplier_updated')
        ->and($event->aggregateId())->toBe($id)
        ->and($event->legalName)->toBe('Razón Social S.A.')
        ->and($event->phone)->toBe('70011002')
        ->and($event->payload())->toMatchArray([
            'legal_name' => 'Razón Social S.A.',
            'country' => 'BO',
            'currency' => 'BOB',
            'default_incoterm' => 'EXW',
            'contact_name' => 'Contacto',
            'email' => 'contacto@dismac.test',
            'phone' => '70011002',
        ]);
});

it('SupplierUpdated admite teléfono nulo', function (): void {
    $event = new SupplierUpdated(
        aggregateId: Uuid::generate()->value,
        legalName: 'Sin Teléfono S.A.',
        country: 'BO',
        currency: 'BOB',
        defaultIncoterm: 'FOB',
        contactName: 'Contacto',
        email: 'sin-tel@dismac.test',
        phone: null,
    );

    expect($event->payload()['phone'])->toBeNull();
});

it('PurchaseOrderCancelled transporta el número de la orden', function (): void {
    $id = Uuid::generate()->value;
    $event = new PurchaseOrderCancelled($id, 'PO-000123');

    expect($event->eventName())->toBe('procurement.purchase_order_cancelled')
        ->and($event->aggregateId())->toBe($id)
        ->and($event->number)->toBe('PO-000123')
        ->and($event->payload())->toBe(['number' => 'PO-000123']);
});

it('PurchaseOrderClosed transporta el número de la orden', function (): void {
    $id = Uuid::generate()->value;
    $event = new PurchaseOrderClosed($id, 'PO-000999');

    expect($event->eventName())->toBe('procurement.purchase_order_closed')
        ->and($event->aggregateId())->toBe($id)
        ->and($event->number)->toBe('PO-000999')
        ->and($event->payload())->toBe(['number' => 'PO-000999']);
});
