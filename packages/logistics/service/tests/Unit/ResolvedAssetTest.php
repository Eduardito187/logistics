<?php

declare(strict_types=1);

use Logistics\Service\Domain\Event\ServiceOrderResolved;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ResolvedAsset;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceType;

/**
 * Orden de REPARACIÓN en sitio, lista para resolver con un activo valorizable (5.2).
 */
function repairOrderOnSite(): ServiceOrder
{
    $order = ServiceOrder::create(
        ServiceOrderId::generate(),
        'SVC-REPAIR-1',
        ServiceType::Repair,
        'Ana Gutierrez',
        null,
        'Av. Siempre Viva 123',
        null,
        ServiceSchedule::of(new DateTimeImmutable('2026-12-10'), 'morning'),
    );
    $order->assignTechnician('42');
    $order->markOnSite();
    $order->releaseEvents();

    return $order;
}

it('ResolvedAsset valida SKU, cantidad, valor y nodo, y colapsa la condición vacía a null', function (): void {
    $asset = ResolvedAsset::of('SKU-1', 2, 20000, 'node-1', '  ', 'bob');

    expect($asset->sku)->toBe('SKU-1')
        ->and($asset->baseValueCents)->toBe(20000)
        ->and($asset->conditionCode)->toBeNull()
        ->and($asset->currency)->toBe('BOB')
        ->and($asset->toArray()['base_value_cents'])->toBe(20000);

    expect(fn () => ResolvedAsset::of('', 1, 100, 'node-1'))->toThrow(ServiceException::class);
    expect(fn () => ResolvedAsset::of('SKU-1', 0, 100, 'node-1'))->toThrow(ServiceException::class);
    expect(fn () => ResolvedAsset::of('SKU-1', 1, -1, 'node-1'))->toThrow(ServiceException::class);
    expect(fn () => ResolvedAsset::of('SKU-1', 1, 100, ''))->toThrow(ServiceException::class);
});

it('resolver una reparación con activo arrastra el bloque restock en el evento', function (): void {
    $order = repairOrderOnSite();

    $order->resolve(
        ServiceEvidence::of(['https://cdn.test/pod.jpg']),
        ResolvedAsset::of('SKU-1', 1, 20000, 'node-1', 'repaired', 'BOB'),
    );

    $events = $order->releaseEvents();
    /** @var ServiceOrderResolved $resolved */
    $resolved = $events[0];
    expect($resolved)->toBeInstanceOf(ServiceOrderResolved::class)
        ->and($resolved->payload()['restock'])->toBe([
            'sku' => 'SKU-1',
            'quantity' => 1,
            'base_value_cents' => 20000,
            'node_id' => 'node-1',
            'condition' => 'repaired',
            'currency' => 'BOB',
        ]);
});

it('resolver sin activo deja restock en null (compatibilidad)', function (): void {
    $order = repairOrderOnSite();

    $order->resolve(ServiceEvidence::of(['https://cdn.test/pod.jpg']));

    $events = $order->releaseEvents();
    /** @var ServiceOrderResolved $resolved */
    $resolved = $events[0];
    expect($resolved->payload()['restock'])->toBeNull();
});
