<?php

declare(strict_types=1);

use Logistics\Capacity\Domain\Event\DispatchSlotBlocked;
use Logistics\Capacity\Domain\Event\DispatchSlotUnblocked;
use Logistics\Capacity\Domain\ValueObject\ServiceShiftId;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura pura (sin BD) de los eventos de franja de despacho y del id tipado ServiceShiftId.
 * Ejercita nombre de evento, payload y los helpers heredados de BaseDomainEvent/AbstractId.
 */
it('expone nombre y payload del bloqueo de franja', function (): void {
    $aggregateId = Uuid::generate()->value;
    $event = new DispatchSlotBlocked($aggregateId, '2026-02-10', '09:00-12:00', 'muni-123', 'holiday');

    expect($event->eventName())->toBe('capacity.dispatch_slot_blocked')
        ->and($event->aggregateId())->toBe($aggregateId)
        ->and($event->payload())->toBe([
            'date' => '2026-02-10',
            'time_slot' => '09:00-12:00',
            'municipality_id' => 'muni-123',
            'reason' => 'holiday',
        ]);
});

it('acepta franja global (sin municipio) en el bloqueo', function (): void {
    $event = new DispatchSlotBlocked(Uuid::generate()->value, '2026-02-10', '09:00-12:00', null, 'maintenance');

    expect($event->payload()['municipality_id'])->toBeNull();
});

it('expone nombre y payload del desbloqueo de franja', function (): void {
    $aggregateId = Uuid::generate()->value;
    $event = new DispatchSlotUnblocked($aggregateId, '2026-02-10', '09:00-12:00', null);

    expect($event->eventName())->toBe('capacity.dispatch_slot_unblocked')
        ->and($event->payload())->toBe([
            'date' => '2026-02-10',
            'time_slot' => '09:00-12:00',
            'municipality_id' => null,
        ]);
});

it('genera y reconstruye el id tipado de un turno de servicio', function (): void {
    $id = ServiceShiftId::generate();
    $same = ServiceShiftId::fromString($id->toString());

    expect($id->equals($same))->toBeTrue()
        ->and((string) $id)->toBe($id->toString())
        ->and(ServiceShiftId::fromUuid($id->uuid)->equals($id))->toBeTrue();
});
