<?php

declare(strict_types=1);

use Logistics\Procurement\Domain\Event\SupplierActivated;
use Logistics\Procurement\Domain\Event\SupplierRegistered;
use Logistics\Procurement\Domain\Event\SupplierSuspended;
use Logistics\Procurement\Domain\Event\SupplierUpdated;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Procurement\Domain\ValueObject\ContactInfo;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Domain\ValueObject\SupplierStatus;

const SUPPLIERTEST_EMAIL = 'a@b.co';

function procurementRegisterSupplier(): Supplier
{
    return Supplier::register(
        SupplierId::generate(),
        'Industrias Metalúrgicas del Sur S.A.',
        'NIT-6001001',
        'bo',
        'bob',
        'exw',
        ContactInfo::of('Ricardo Montaño', 'compras@imetalsur.bo', '70022001'),
    );
}

it('da de alta un proveedor activo y normaliza país/moneda/incoterm', function (): void {
    $supplier = procurementRegisterSupplier();

    expect($supplier->status())->toBe(SupplierStatus::Active)
        ->and($supplier->country())->toBe('BO')
        ->and($supplier->currency())->toBe('BOB')
        ->and($supplier->defaultIncoterm())->toBe('EXW')
        ->and($supplier->taxId())->toBe('NIT-6001001');

    $events = $supplier->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(SupplierRegistered::class)
        ->and($events[0]->eventName())->toBe('procurement.supplier_registered')
        ->and($events[0]->payload()['country'])->toBe('BO');
});

it('rechaza país que no sea ISO-2 o moneda que no sea ISO-3', function (callable $build): void {
    expect($build)->toThrow(ProcurementException::class);
})->with([
    'país inválido' => [fn () => Supplier::register(SupplierId::generate(), 'ACME', 'NIT-1', 'BOL', 'BOB', 'EXW', ContactInfo::of('A', SUPPLIERTEST_EMAIL))],
    'moneda inválida' => [fn () => Supplier::register(SupplierId::generate(), 'ACME', 'NIT-1', 'BO', 'BO', 'EXW', ContactInfo::of('A', SUPPLIERTEST_EMAIL))],
    'incoterm vacío' => [fn () => Supplier::register(SupplierId::generate(), 'ACME', 'NIT-1', 'BO', 'BOB', '  ', ContactInfo::of('A', SUPPLIERTEST_EMAIL))],
]);

it('actualiza datos editables y graba el evento', function (): void {
    $supplier = procurementRegisterSupplier();
    $supplier->releaseEvents();

    $supplier->updateDetails('Nuevo Nombre S.A.', 'PE', 'USD', 'FOB', ContactInfo::of('Ana', 'ana@x.co'));

    expect($supplier->legalName())->toBe('Nuevo Nombre S.A.')
        ->and($supplier->country())->toBe('PE')
        ->and($supplier->currency())->toBe('USD')
        ->and($supplier->defaultIncoterm())->toBe('FOB');

    $events = $supplier->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(SupplierUpdated::class);
});

it('se suspende y se reactiva grabando los cambios', function (): void {
    $supplier = procurementRegisterSupplier();
    $supplier->releaseEvents();

    $supplier->suspend();
    expect($supplier->status())->toBe(SupplierStatus::Suspended);

    $supplier->activate();
    expect($supplier->status())->toBe(SupplierStatus::Active);

    $events = $supplier->releaseEvents();
    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(SupplierSuspended::class)
        ->and($events[1])->toBeInstanceOf(SupplierActivated::class);
});

it('es idempotente al suspender dos veces', function (): void {
    $supplier = procurementRegisterSupplier();
    $supplier->releaseEvents();

    $supplier->suspend();
    $supplier->releaseEvents();
    $supplier->suspend();

    expect($supplier->releaseEvents())->toBe([]);
});
