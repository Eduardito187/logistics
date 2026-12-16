<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\SimpleStart;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// La home «¿Qué querés hacer hoy?»: tarjetas de tarea grandes, filtradas por permiso. Es la entrada del panel
// para CUALQUIER rol (cada quien ve solo sus tarjetas). Reusa el kit DisTrack (section-hub + task-card).

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

it('renderiza la home para un admin con sus tarjetas', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    $cards = Livewire::test(SimpleStart::class)->assertOk()->instance()->cards();

    expect($cards)->not->toBeEmpty();
    // Cada tarjeta trae su forma mínima (label + url).
    foreach ($cards as $card) {
        expect($card)->toHaveKeys(['label', 'url', 'tone'])
            ->and($card['label'])->not->toBe('')
            ->and($card['url'])->not->toBe('');
    }
});

it('incluye un acceso directo al hub de la red para el admin', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    $urls = array_map(static fn (array $c): string => $c['url'], Livewire::test(SimpleStart::class)->instance()->cards());

    expect(implode('|', $urls))->toContain('/network');
});

it('la home es accesible para un rol de campo (ve menos tarjetas, no cero pantalla)', function (): void {
    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    // Un rol de campo PUEDE entrar a la home; las tarjetas se filtran por su acceso.
    expect(SimpleStart::canAccess())->toBeTrue();
    Livewire::test(SimpleStart::class)->assertOk();
});
