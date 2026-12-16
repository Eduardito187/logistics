<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\AccessControlHub;
use App\Filament\Pages\IntegrationsHub;
use App\Filament\Pages\NotificationsSettingsHub;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Hubs del grupo «Settings»: declutter de ~16 ítems técnicos en 3 hubs (seguridad, integraciones, mensajería).
// Cada hub ofrece tarjetas de tarea filtradas por permiso y se gatea igual que los recursos que agrupa.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

function settingsHubActAs(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('renderiza los tres hubs de Settings para un admin', function (): void {
    settingsHubActAs(Role::Admin);

    Livewire::test(AccessControlHub::class)->assertOk();
    Livewire::test(IntegrationsHub::class)->assertOk();
    Livewire::test(NotificationsSettingsHub::class)->assertOk();
});

it('ofrece tarjetas en cada hub para un admin', function (): void {
    settingsHubActAs(Role::Admin);

    expect(Livewire::test(AccessControlHub::class)->instance()->cards())->not->toBeEmpty()
        ->and(Livewire::test(IntegrationsHub::class)->instance()->cards())->not->toBeEmpty()
        ->and(Livewire::test(NotificationsSettingsHub::class)->instance()->cards())->not->toBeEmpty();
});

it('gatea los hubs admin-only solo a administradores', function (): void {
    settingsHubActAs(Role::Admin);
    expect(AccessControlHub::canAccess())->toBeTrue()
        ->and(IntegrationsHub::canAccess())->toBeTrue();

    // Un supervisor es oficina pero NO admin: no ve seguridad ni integraciones.
    settingsHubActAs(Role::Supervisor);
    expect(AccessControlHub::canAccess())->toBeFalse()
        ->and(IntegrationsHub::canAccess())->toBeFalse();

    // Un rol de campo tampoco.
    settingsHubActAs(Role::Chofer);
    expect(AccessControlHub::canAccess())->toBeFalse()
        ->and(IntegrationsHub::canAccess())->toBeFalse();
});

it('deja el hub de notificaciones a la oficina y filtra las tarjetas por permiso', function (): void {
    // Admin (oficina + admin): ve el hub y todas sus tarjetas, incluidas las admin-only.
    settingsHubActAs(Role::Admin);
    $adminCards = Livewire::test(NotificationsSettingsHub::class)->instance()->cards();

    // Supervisor (oficina, no admin): ve el hub, pero solo los catálogos que puede tocar (menos tarjetas).
    settingsHubActAs(Role::Supervisor);
    expect(NotificationsSettingsHub::canAccess())->toBeTrue();
    $supervisorCards = Livewire::test(NotificationsSettingsHub::class)->instance()->cards();
    expect(count($supervisorCards))->toBeLessThan(count($adminCards))
        ->and($supervisorCards)->not->toBeEmpty();

    // Un rol de campo no ve el hub de settings.
    settingsHubActAs(Role::Chofer);
    expect(NotificationsSettingsHub::canAccess())->toBeFalse();
});
