<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\PlanGuide;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Smoke test del asistente guiado «Modo simple» para planificar la ruta del día: render, gating por rol
// y avance de paso. No ejercita el cálculo real de rutas (eso vive en el contexto Planning y sus workers);
// aquí solo se verifica que la página monta y que el flujo paso-a-paso avanza.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza el asistente guiado de planificación para el admin', function (): void {
    Livewire::test(PlanGuide::class)->assertOk();

    expect(PlanGuide::canAccess())->toBeTrue();
});

it('arranca en el paso 1 con el día de hoy por defecto', function (): void {
    Livewire::test(PlanGuide::class)
        ->assertSet('step', 1)
        ->assertSet('day', now()->format('Y-m-d'));
});

it('avanza de paso con nextStep y vuelve con previousStep', function (): void {
    Livewire::test(PlanGuide::class)
        ->assertSet('step', 1)
        ->call('nextStep')
        ->assertSet('step', 2)
        ->call('previousStep')
        ->assertSet('step', 1);
});

it('queda fuera del menú de navegación', function (): void {
    expect(PlanGuide::shouldRegisterNavigation())->toBeFalse();
});
