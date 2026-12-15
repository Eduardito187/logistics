<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Support\MobileNavItems;
use App\Models\User;
use Filament\Facades\Filament;

// Barra inferior de navegación mobile: las pocas tareas núcleo al alcance del pulgar, filtradas por permiso.
// "Inicio" siempre está; el resto aparece según el acceso del rol. Como máximo 5 ítems.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

it('para un admin ofrece varios ítems, Inicio incluido, como máximo 5', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    $items = MobileNavItems::visible();

    expect($items)->not->toBeEmpty()
        ->and(count($items))->toBeLessThanOrEqual(5);

    foreach ($items as $item) {
        expect($item)->toHaveKeys(['label', 'icon', 'url', 'active'])
            ->and($item['icon'])->toStartWith('heroicon-')
            ->and($item['url'])->not->toBe('');
    }

    // Inicio (home de tareas) es el ancla: siempre presente para una cuenta de admin.
    $labels = array_map(static fn (array $i): string => $i['label'], $items);
    expect($labels)->toContain(__('Home'));
});

it('un rol de campo igual tiene al menos Inicio en la barra', function (): void {
    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    $items = MobileNavItems::visible();
    $labels = array_map(static fn (array $i): string => $i['label'], $items);

    expect($items)->not->toBeEmpty()
        ->and($labels)->toContain(__('Home'));
});
