<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\DispatchGuide;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Smoke test del asistente guiado de despacho (Modo simple, Fase 3): render, gating de oficina y que el
// asistente avanza de paso. No ejercita el despacho real (eso pasa por el CommandBus del cockpit).

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza el asistente de despacho para el admin', function (): void {
    Livewire::test(DispatchGuide::class)->assertOk();
});

it('deja entrar a la oficina (admin)', function (): void {
    expect(DispatchGuide::canAccess())->toBeTrue();
});

it('arranca en el paso 1 con el día de hoy por defecto', function (): void {
    Livewire::test(DispatchGuide::class)
        ->assertSet('step', 1)
        ->assertSet('day', now()->toDateString());
});

it('avanza al siguiente paso al tocar continuar', function (): void {
    Livewire::test(DispatchGuide::class)
        ->assertSet('step', 1)
        ->call('nextStep')
        ->assertSet('step', 2);
});

it('elige un pedido y pasa a la pantalla de confirmación', function (): void {
    Livewire::test(DispatchGuide::class)
        ->call('chooseShipment', '00000000-0000-0000-0000-000000000000')
        ->assertSet('step', 3)
        ->assertSet('selectedShipmentId', '00000000-0000-0000-0000-000000000000');
});

it('reinicia el asistente al primer paso', function (): void {
    Livewire::test(DispatchGuide::class)
        ->call('nextStep')
        ->call('nextStep')
        ->call('restart')
        ->assertSet('step', 1)
        ->assertSet('selectedShipmentId', null);
});
