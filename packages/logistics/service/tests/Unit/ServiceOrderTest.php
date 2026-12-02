<?php

declare(strict_types=1);

use Logistics\Service\Domain\Event\ServiceOrderCancelled;
use Logistics\Service\Domain\Event\ServiceOrderCreated;
use Logistics\Service\Domain\Event\ServiceOrderMarkedOnSite;
use Logistics\Service\Domain\Event\ServiceOrderRescheduled;
use Logistics\Service\Domain\Event\ServiceOrderResolved;
use Logistics\Service\Domain\Event\ServiceOrderTechnicianAssigned;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ChecklistItem;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceStatus;
use Logistics\Service\Domain\ValueObject\ServiceType;

/**
 * Agenda de demo: mañana del día siguiente a una fecha fija.
 */
function serviceSchedule(string $date = '2026-12-10', string $window = 'morning'): ServiceSchedule
{
    return ServiceSchedule::of(new DateTimeImmutable($date), $window);
}

/**
 * Orden de servicio recién agendada (sin técnico), lista para ejercitar las transiciones.
 */
function serviceOrder(?string $technicianId = null): ServiceOrder
{
    return ServiceOrder::create(
        ServiceOrderId::generate(),
        'SVC-000001',
        ServiceType::Install,
        'Ana Gutierrez',
        null,
        'Av. Siempre Viva 123',
        null,
        serviceSchedule(),
        $technicianId,
    );
}

function serviceEvidence(): ServiceEvidence
{
    return ServiceEvidence::of(['https://cdn.test/pod.jpg'], [ChecklistItem::of('Device powers on', true)]);
}

it('nace agendada y registra el evento de creación', function (): void {
    $order = serviceOrder();

    expect($order->status())->toBe(ServiceStatus::Scheduled);

    $events = $order->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ServiceOrderCreated::class)
        ->and($events[0]->eventName())->toBe('service.service_order_created');
});

it('nace de un pedido cuando tiene origen', function (): void {
    $order = ServiceOrder::create(
        ServiceOrderId::generate(),
        'SVC-000002',
        ServiceType::Repair,
        'Carlos Mendez',
        null,
        'Calle Falsa 1',
        ServiceOrigin::of(ServiceOriginKind::Order, 'ORD-5541'),
        serviceSchedule(),
    );

    expect($order->origin()?->reference)->toBe('ORD-5541')
        ->and($order->origin()?->kind)->toBe(ServiceOriginKind::Order);
});

it('asigna técnico y permite marcar en sitio, luego resolver con evidencia', function (): void {
    $order = serviceOrder();
    $order->assignTechnician('42');
    $order->markOnSite();
    expect($order->status())->toBe(ServiceStatus::OnSite);

    $order->resolve(serviceEvidence());
    expect($order->status())->toBe(ServiceStatus::Resolved)
        ->and($order->evidence()?->photoUrls)->toBe(['https://cdn.test/pod.jpg']);

    $events = $order->releaseEvents();
    expect($events[0])->toBeInstanceOf(ServiceOrderCreated::class)
        ->and($events[1])->toBeInstanceOf(ServiceOrderTechnicianAssigned::class)
        ->and($events[2])->toBeInstanceOf(ServiceOrderMarkedOnSite::class)
        ->and($events[3])->toBeInstanceOf(ServiceOrderResolved::class);
});

it('no permite marcar en sitio sin técnico asignado', function (): void {
    $order = serviceOrder();

    expect(fn () => $order->markOnSite())->toThrow(ServiceException::class);
});

it('no permite resolver una orden que no está en sitio', function (): void {
    $order = serviceOrder('42');

    expect(fn () => $order->resolve(serviceEvidence()))->toThrow(ServiceException::class);
});

it('exige al menos una foto para resolver (evidencia requerida)', function (): void {
    expect(fn () => ServiceEvidence::of([], [ChecklistItem::of('Check', true)]))
        ->toThrow(ServiceException::class);
});

it('reprograma y vuelve al estado reprogramada', function (): void {
    $order = serviceOrder('42');
    $order->reschedule(serviceSchedule('2026-12-20', 'afternoon'), 'Customer not available');

    expect($order->status())->toBe(ServiceStatus::Rescheduled)
        ->and($order->schedule()->date->format('Y-m-d'))->toBe('2026-12-20');

    $events = $order->releaseEvents();
    expect($events[1])->toBeInstanceOf(ServiceOrderRescheduled::class);
});

it('puede marcar en sitio desde reprogramada', function (): void {
    $order = serviceOrder('42');
    $order->reschedule(serviceSchedule('2026-12-20'), 'Customer not available');
    $order->markOnSite();

    expect($order->status())->toBe(ServiceStatus::OnSite);
});

it('cancela una orden no terminal y registra el evento', function (): void {
    $order = serviceOrder();
    $order->cancel('Duplicate request');

    expect($order->status())->toBe(ServiceStatus::Cancelled);
    $events = $order->releaseEvents();
    expect($events[1])->toBeInstanceOf(ServiceOrderCancelled::class);
});

it('no permite reprogramar ni cancelar una orden resuelta', function (): void {
    $order = serviceOrder('42');
    $order->markOnSite();
    $order->resolve(serviceEvidence());

    expect(fn () => $order->reschedule(serviceSchedule(), 'x'))->toThrow(ServiceException::class);
    expect(fn () => $order->cancel('x'))->toThrow(ServiceException::class);
});

it('no permite asignar técnico a una orden terminal', function (): void {
    $order = serviceOrder();
    $order->cancel('Duplicate request');

    expect(fn () => $order->assignTechnician('42'))->toThrow(ServiceException::class);
});

it('marcar en sitio es idempotente', function (): void {
    $order = serviceOrder('42');
    $order->markOnSite();
    $order->releaseEvents();
    $order->markOnSite();

    expect($order->releaseEvents())->toBe([]);
});
