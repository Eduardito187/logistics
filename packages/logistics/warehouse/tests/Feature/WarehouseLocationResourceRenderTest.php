<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\CreateWarehouseLocation;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\ListWarehouseLocations;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\ViewWarehouseLocation;

/**
 * Cobertura de la Resource Filament del maestro de ubicaciones (grupo Network). Montar el listado ejecuta
 * table() (columnas, filtro por estado, acciones activar/desactivar); montar la vista de detalle renderiza
 * el infolist y el formateador legible del nodo; montar el alta ejecuta el formulario. Corre contra
 * logistics_test; skip sin PostgreSQL.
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

it('renderiza el listado de ubicaciones', function (): void {
    WarehouseLocationRecord::factory()->create();

    Livewire::test(ListWarehouseLocations::class)->assertOk();
});

it('aplica el filtro por estado sin romper', function (): void {
    WarehouseLocationRecord::factory()->create();
    WarehouseLocationRecord::factory()->inactive()->create();

    Livewire::test(ListWarehouseLocations::class)
        ->set('tableFilters.active.value', '1')
        ->assertOk()
        ->set('tableFilters.active.value', '0')
        ->assertOk();
});

it('renderiza el formulario de alta', function (): void {
    Livewire::test(CreateWarehouseLocation::class)->assertOk();
});

it('renderiza la vista de detalle de una ubicación', function (): void {
    $record = WarehouseLocationRecord::factory()->create();

    Livewire::test(ViewWarehouseLocation::class, ['record' => $record->getKey()])->assertOk();
});
