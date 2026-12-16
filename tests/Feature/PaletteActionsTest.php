<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Support\PaletteActions;
use App\Models\User;
use Filament\Facades\Filament;

// Acciones de salto rápido del command palette (Ola 10): se resuelven server-side con el MISMO gating por
// permiso que el resto del admin, así el usuario solo ve lo que puede abrir. Deben ser tolerantes (nunca
// lanzar) y entregar siempre una forma consistente para el cliente.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

/**
 * Acciones visibles para un usuario con el rol dado.
 *
 * @return list<array{label: string, icon: string, url: string, keywords: string}>
 */
function actionsFor(Role $role): array
{
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return PaletteActions::visible();
}

it('para el admin devuelve acciones con forma consistente y URL resoluble', function (): void {
    $actions = actionsFor(Role::Admin);

    expect($actions)->not->toBeEmpty();

    foreach ($actions as $action) {
        expect($action)->toHaveKeys(['label', 'icon', 'url', 'keywords'])
            ->and($action['label'])->toBeString()->not->toBe('')
            ->and($action['url'])->toBeString()->not->toBe('');
    }
});

it('es tolerante y respeta el gating: el admin ve al menos tantas acciones como un rol de campo', function (): void {
    $adminCount = count(actionsFor(Role::Admin));
    $driverCount = count(actionsFor(Role::Chofer));

    // El chofer no debería ver más accesos que el admin (el admin accede a todo); y nada lanza.
    expect($adminCount)->toBeGreaterThanOrEqual($driverCount);
});
