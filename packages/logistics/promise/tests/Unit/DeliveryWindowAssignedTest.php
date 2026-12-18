<?php

declare(strict_types=1);

use Logistics\Promise\Domain\Event\DeliveryWindowAssigned;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/*
| Evento de dominio: se asignó automáticamente una ventana de entrega a un envío. El agregado emisor es el
| envío (su id). Extiende BaseDomainEvent: se afirma el nombre, el agregado, los getters y el payload. No
| recibe occurredAt: lo resuelve la base.
*/

it('expone el nombre del evento, el agregado (envío) y el payload', function (): void {
    $event = new DeliveryWindowAssigned('shipment-9', '2026-12-18', 'morning', '09:00', '13:00', 'auto');

    expect($event)->toBeInstanceOf(BaseDomainEvent::class)
        ->and($event->eventName())->toBe('promise.delivery_window_assigned')
        ->and($event->aggregateId())->toBe('shipment-9')
        ->and($event->slotDate)->toBe('2026-12-18')
        ->and($event->timeSlot)->toBe('morning')
        ->and($event->windowStart)->toBe('09:00')
        ->and($event->windowEnd)->toBe('13:00')
        ->and($event->slotSource)->toBe('auto')
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class)
        ->and($event->payload())->toBe([
            'shipment_id' => 'shipment-9',
            'slot_date' => '2026-12-18',
            'time_slot' => 'morning',
            'window_start' => '09:00',
            'window_end' => '13:00',
            'slot_source' => 'auto',
        ]);
});

it('resuelve un eventId propio aunque no se lo pasen', function (): void {
    $event = new DeliveryWindowAssigned('shipment-9', '2026-12-18', 'afternoon', '14:00', '18:00', 'auto');

    expect($event->eventId()->value)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/');
});
