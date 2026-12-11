<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\ReceiveGuide;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Smoke test del asistente guiado «Modo simple» para recibir mercadería: monta la página, confirma el
// alcance de oficina y verifica que avanza de pantalla. No ejercita el despacho de comandos (eso vive en
// el cockpit InboundBoard); aquí solo probamos el envoltorio guiado y su navegación por pasos.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza el asistente guiado de recepción para el admin', function (): void {
    Livewire::test(ReceiveGuide::class)->assertOk();

    expect(ReceiveGuide::canAccess())->toBeTrue();
});

it('avanza de la pantalla de explicación a la de elegir envío', function (): void {
    Livewire::test(ReceiveGuide::class)
        ->assertSet('step', 1)
        ->call('nextStep')
        ->assertSet('step', 2)
        ->assertOk();
});

it('reinicia el asistente y limpia la selección', function (): void {
    Livewire::test(ReceiveGuide::class)
        ->call('selectAsn', 'asn-123', 'announced', 'Acme', 'Central')
        ->assertSet('step', 3)
        ->assertSet('selectedAsnId', 'asn-123')
        ->call('restart')
        ->assertSet('step', 1)
        ->assertSet('selectedAsnId', null);
});
