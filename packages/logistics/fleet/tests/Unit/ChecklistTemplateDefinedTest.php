<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\Event\ChecklistTemplateDefined;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Evento de dominio: se definió (alta o reemplazo) una plantilla del checklist pre-salida.
 */
it('expone el id del agregado, el nombre y los datos de la plantilla', function (): void {
    $items = [
        ['key' => 'brakes', 'label' => 'Frenos', 'category' => 'safety', 'criticality' => 'critical', 'requires_photo' => false],
    ];
    $event = new ChecklistTemplateDefined('tpl-1', 'Default', 'truck', true, $items);

    expect($event->aggregateId())->toBe('tpl-1')
        ->and($event->aggregateId)->toBe('tpl-1')
        ->and($event->name)->toBe('Default')
        ->and($event->vehicleType)->toBe('truck')
        ->and($event->active)->toBeTrue()
        ->and($event->items)->toBe($items);
});

it('acepta un tipo de vehículo nulo', function (): void {
    $event = new ChecklistTemplateDefined('tpl-2', 'Generic', null, false, []);

    expect($event->vehicleType)->toBeNull()
        ->and($event->active)->toBeFalse()
        ->and($event->items)->toBe([]);
});

it('nombra el evento y arma el payload', function (): void {
    $items = [
        ['key' => 'engine', 'label' => 'Motor', 'category' => 'mechanical', 'criticality' => 'critical', 'requires_photo' => true],
    ];
    $event = new ChecklistTemplateDefined('tpl-1', 'Default', 'truck', true, $items);

    expect($event->eventName())->toBe('fleet.checklist_template_defined')
        ->and($event->payload())->toBe([
            'name' => 'Default',
            'vehicle_type' => 'truck',
            'active' => true,
            'items' => $items,
        ]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new ChecklistTemplateDefined('tpl-1', 'Default', null, true, []);

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
