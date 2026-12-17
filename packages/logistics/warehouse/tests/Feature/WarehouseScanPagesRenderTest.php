<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseCycleCountRecord;
use Logistics\Warehouse\Presentation\Filament\Pages\CycleCount;
use Logistics\Warehouse\Presentation\Filament\Pages\PutAwayScan;

/**
 * Cobertura de las páginas de operación del WMS (grupo «Move goods», F10.1/F10.2): "Put-away (scan)" y
 * "Cycle count". Montarlas como admin ejecuta getViewData()/recentCounts() y renderiza la vista; montar la
 * acción de cabecera arma su schema() (selects server-side, sugerencia de slotting). También verifica las
 * dos puertas del alcance (W-053). Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('renderiza la página de conteo cíclico en estado vacío', function (): void {
    Livewire::test(CycleCount::class)->assertOk();
});

it('renderiza la página de conteo cíclico con conteos recientes', function (): void {
    WarehouseCycleCountRecord::factory()->create();

    Livewire::test(CycleCount::class)->assertOk();
});

it('monta la acción de registrar conteo (arma su formulario)', function (): void {
    Livewire::test(CycleCount::class)
        ->mountAction('recordCount')
        ->assertOk();
});

it('renderiza la página de put-away (scan)', function (): void {
    Livewire::test(PutAwayScan::class)->assertOk();
});

it('monta la acción de escaneo y put-away (arma su formulario)', function (): void {
    Livewire::test(PutAwayScan::class)
        ->mountAction('putAway')
        ->assertOk();
});

it('deja ver y ajustar a la oficina administradora en ambas páginas', function (): void {
    expect(CycleCount::canAccess())->toBeTrue()
        ->and(PutAwayScan::canAccess())->toBeTrue()
        ->and(CycleCount::canAdjustInventory())->toBeTrue();
});

it('bloquea las páginas de almacén a un rol de campo', function (): void {
    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    expect(CycleCount::canAccess())->toBeFalse()
        ->and(PutAwayScan::canAccess())->toBeFalse();
});
