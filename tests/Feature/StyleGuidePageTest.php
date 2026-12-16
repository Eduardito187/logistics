<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\StyleGuide;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Guia de estilo viva (Ola 8 — un solo sistema de diseno): pagina interna SOLO admin que muestra el kit
// distrack/* y los tokens --ds-*. Se gatea igual que los demas recursos admin-only (trait AdminOnly).

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

function styleGuideActAs(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('renderiza la guia de estilo para un admin', function (): void {
    styleGuideActAs(Role::Admin);

    Livewire::test(StyleGuide::class)->assertOk();
});

it('gatea la guia de estilo solo a administradores', function (): void {
    // Admin: la ve.
    styleGuideActAs(Role::Admin);
    expect(StyleGuide::canAccess())->toBeTrue();

    // Supervisor (oficina, no admin): no la ve.
    styleGuideActAs(Role::Supervisor);
    expect(StyleGuide::canAccess())->toBeFalse();

    // Un rol de campo tampoco.
    styleGuideActAs(Role::Chofer);
    expect(StyleGuide::canAccess())->toBeFalse();
});
