<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\SimpleStart;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Home por rol (Ola 7): el mismo gating por tarjeta, pero el ORDEN sale del rol. El campo/oficina que recibe
// ve Recibir/Despachar primero; admin ve todo en el orden del flujo del día (Despachar primero). Es un preset
// de urgencia SOBRE el gating que ya existe: no muestra nada que el rol no pueda abrir.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

/**
 * Etiquetas de las tarjetas visibles, en orden.
 *
 * @return list<string>
 */
function homeLabels(User $user): array
{
    test()->actingAs($user);

    return array_map(
        static fn (array $card): string => $card['label'],
        Livewire::test(SimpleStart::class)->instance()->cards(),
    );
}

it('para el admin la primera tarea del flujo es Despachar (orden por defecto)', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);

    $labels = homeLabels($admin);

    expect($labels)->not->toBeEmpty()
        ->and($labels[0])->toBe(__('Dispatch orders'));
});

it('para un supervisor (orientado a tienda) Recibir va antes que Despachar', function (): void {
    $supervisor = User::factory()->create();
    $supervisor->assignRole(Role::Supervisor);

    $labels = homeLabels($supervisor);
    $receive = array_search(__('Receive goods'), $labels, true);
    $dispatch = array_search(__('Dispatch orders'), $labels, true);

    expect($receive)->not->toBeFalse()
        ->and($dispatch)->not->toBeFalse()
        ->and($receive)->toBeLessThan($dispatch);
    // La tarea que el rol prioriza encabeza la home.
    expect($labels[0])->toBe(__('Receive goods'));
});

it('el reorden por rol no agrega tarjetas que el rol no pueda abrir (admin ve al menos tanto como un rol de campo)', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $adminCount = count(homeLabels($admin));

    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $driverCount = count(homeLabels($driver));

    expect($adminCount)->toBeGreaterThanOrEqual($driverCount);
});
