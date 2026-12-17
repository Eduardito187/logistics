<?php

declare(strict_types=1);

use Logistics\Access\Domain\Event\IntegrationTokenUsed;
use Logistics\Access\Domain\Event\PermissionRegistered;
use Logistics\Access\Domain\Event\RoleDeleted;
use Logistics\Access\Domain\Event\RoleRenamed;
use Logistics\Access\Domain\Event\UserLoggedIn;
use Logistics\Access\Domain\Event\UserRoleRemoved;
use Logistics\Access\Domain\ValueObject\PermissionId;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura pura (sin BD) de eventos de dominio de access y del id tipado PermissionId.
 * Las fechas llevan desplazamiento explícito +00:00 (container La Paz / CI UTC).
 */
it('serializa el uso de un token de integración', function (): void {
    $at = new DateTimeImmutable('2026-03-01T08:30:00+00:00');
    $event = new IntegrationTokenUsed(Uuid::generate()->value, $at);

    expect($event->eventName())->toBe('access.integration_token_used')
        ->and($event->payload())->toBe(['at' => $at->format(DateTimeInterface::ATOM)]);
});

it('serializa el registro de un permiso', function (): void {
    $event = new PermissionRegistered(Uuid::generate()->value, 'orders.view', 'orders', 'view', true);

    expect($event->eventName())->toBe('access.permission_registered')
        ->and($event->payload())->toBe([
            'key' => 'orders.view',
            'group' => 'orders',
            'action' => 'view',
            'is_system' => true,
        ]);
});

it('serializa la eliminación y el renombrado de un rol', function (): void {
    $deleted = new RoleDeleted(Uuid::generate()->value, 'dispatcher');
    $renamed = new RoleRenamed(Uuid::generate()->value, 'Lead Dispatcher');

    expect($deleted->eventName())->toBe('access.role_deleted')
        ->and($deleted->payload())->toBe(['key' => 'dispatcher'])
        ->and($renamed->eventName())->toBe('access.role_renamed')
        ->and($renamed->payload())->toBe(['name' => 'Lead Dispatcher']);
});

it('serializa el inicio de sesión de un usuario', function (): void {
    $at = new DateTimeImmutable('2026-03-01T12:00:00+00:00');
    $event = new UserLoggedIn(Uuid::generate()->value, $at);

    expect($event->eventName())->toBe('access.user_logged_in')
        ->and($event->payload())->toBe(['at' => $at->format(DATE_ATOM)]);
});

it('serializa el retiro de un rol a un usuario', function (): void {
    $event = new UserRoleRemoved(Uuid::generate()->value, 'planner');

    expect($event->eventName())->toBe('access.user_role_removed')
        ->and($event->payload())->toBe(['role_key' => 'planner']);
});

it('genera y reconstruye el id tipado de un permiso', function (): void {
    $id = PermissionId::generate();

    expect(PermissionId::fromString($id->toString())->equals($id))->toBeTrue()
        ->and((string) $id)->toBe($id->toString());
});
