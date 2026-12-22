<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Warehouse\Presentation\Filament\Pages\AutoSlottingPlanner;

/**
 * Cobertura de la página "Auto-slotting plan" (grupo «Move goods», AI-001): montarla como admin ejecuta
 * getViewData()/planMoves() y renderiza la vista (estado vacío sin nodo); montar la acción de cabecera arma su
 * schema (select de nodo buscable, server-side); applySelected() sin selección no rompe. También verifica las
 * dos puertas del alcance (W-053). Corre contra logistics_test; se salta sin PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }

    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza la página del plan de auto-slotting en estado vacío', function (): void {
    Livewire::test(AutoSlottingPlanner::class)->assertOk();
});

it('monta la acción de elegir nodo (arma su formulario)', function (): void {
    Livewire::test(AutoSlottingPlanner::class)
        ->mountAction('chooseNode')
        ->assertOk();
});

it('aplicar sin movimientos seleccionados no rompe la página', function (): void {
    Livewire::test(AutoSlottingPlanner::class)
        ->call('applySelected')
        ->assertOk();
});

it('deja ver y aplicar a la oficina administradora', function (): void {
    expect(AutoSlottingPlanner::canAccess())->toBeTrue()
        ->and(AutoSlottingPlanner::canAdjustInventory())->toBeTrue();
});

it('bloquea la página a un rol de campo', function (): void {
    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    expect(AutoSlottingPlanner::canAccess())->toBeFalse();
});
