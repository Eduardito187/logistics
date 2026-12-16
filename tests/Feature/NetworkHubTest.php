<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\NetworkHub;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Hub de sección «La red»: separa los nodos por tipo (tiendas / CDs / puntos de recojo), no todo mezclado.
// Se monta como cualquier página y ofrece tarjetas de tarea filtradas por permiso.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza el hub de la red', function (): void {
    Livewire::test(NetworkHub::class)->assertOk();
});

it('ofrece tarjetas separadas por familia de nodo, prefiltradas por tipo', function (): void {
    $cards = Livewire::test(NetworkHub::class)->instance()->cards();

    expect($cards)->not->toBeEmpty();

    // Hay tarjetas que entran al directorio ya filtrado por su pestaña (activeTab) — tiendas, CDs, puntos de recojo.
    $prefiltered = array_filter($cards, static fn (array $c): bool => str_contains($c['url'], 'activeTab='));
    $tabs = array_map(
        static fn (array $c): string => (string) parse_url($c['url'], PHP_URL_QUERY),
        $prefiltered,
    );
    $joined = implode('|', $tabs);

    expect($prefiltered)->not->toBeEmpty()
        ->and($joined)->toContain('stores')
        ->and($joined)->toContain('distribution_centers')
        ->and($joined)->toContain('pickup_points');
});

it('gatea el hub a oficina (admin), no a un rol de campo', function (): void {
    expect(NetworkHub::canAccess())->toBeTrue();

    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);
    expect(NetworkHub::canAccess())->toBeFalse();
});
