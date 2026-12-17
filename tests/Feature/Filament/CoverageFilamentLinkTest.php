<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\ControlTower;
use App\Filament\Support\FilamentLink;
use App\Models\User;
use Filament\Facades\Filament;

// Cobertura del resolutor TOLERANTE de enlaces de Filament: devuelve la URL solo si la clase existe y el
// usuario puede acceder (canAccess), y null en cualquier otro caso, sin lanzar nunca. Es el punto único del
// filtrado por rol de las tarjetas de tarea y de la barra mobile.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
    Filament::setCurrentPanel('admin');
    $this->withoutVite();
});

it('devuelve null para una clase inexistente sin lanzar', function (): void {
    expect(FilamentLink::resolve('App\\Filament\\Pages\\NoExisteEstaPagina'))->toBeNull();
});

it('devuelve la URL de una página a la que el admin puede acceder', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    $url = FilamentLink::resolve(ControlTower::class);

    expect($url)->toBeString()
        ->and($url)->toContain('/admin');
});

it('devuelve null cuando nadie puede acceder al destino (sin sesión)', function (): void {
    // Sin usuario autenticado, ControlTower::canAccess() es false → sin URL.
    expect(FilamentLink::resolve(ControlTower::class))->toBeNull();
});
