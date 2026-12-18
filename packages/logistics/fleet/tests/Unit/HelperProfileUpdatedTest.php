<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\Event\HelperProfileUpdated;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Evento de dominio: se actualizaron los datos personales (perfil) de un ayudante. El payload llega ya
 * en forma primitiva desde HelperProfile::toArray().
 */
it('expone el id del ayudante y el perfil en forma primitiva', function (): void {
    $profile = ['full_name' => 'Juan Perez', 'phone' => '+59170000000', 'national_id' => '1234567'];
    $event = new HelperProfileUpdated('helper-1', $profile);

    expect($event->aggregateId())->toBe('helper-1')
        ->and($event->profile)->toBe($profile);
});

it('el payload es el perfil tal cual', function (): void {
    $profile = ['full_name' => 'Juan Perez', 'phone' => '+59170000000'];
    $event = new HelperProfileUpdated('helper-1', $profile);

    expect($event->eventName())->toBe('fleet.helper.profile_updated')
        ->and($event->payload())->toBe($profile);
});

it('acepta un perfil vacío', function (): void {
    $event = new HelperProfileUpdated('helper-2', []);

    expect($event->profile)->toBe([])
        ->and($event->payload())->toBe([]);
});

it('resuelve eventId y occurredAt desde la base', function (): void {
    $event = new HelperProfileUpdated('helper-1', []);

    expect($event->eventId())->toBeInstanceOf(Uuid::class)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class);
});
