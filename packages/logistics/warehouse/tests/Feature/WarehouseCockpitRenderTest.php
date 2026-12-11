<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Presentation\Filament\Pages\WarehouseCockpit;

/**
 * Cobertura del cockpit de almacén (W-042). Montar la página ejecuta getViewData() (las métricas de salud
 * derivadas de los read models) y renderiza la vista, con datos y en estado vacío; cambiar el nodo
 * seleccionado vuelve a ejecutar el reporte sin romper. También verifica el gate de rol (W-053): un rol de
 * campo no accede. Corre contra logistics_test; skip sin PostgreSQL.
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

it('renderiza el cockpit con datos', function (): void {
    WarehouseLocationRecord::factory()->create();

    Livewire::test(WarehouseCockpit::class)->assertOk();
});

it('renderiza el cockpit en estado vacío (sin ubicaciones)', function (): void {
    Livewire::test(WarehouseCockpit::class)->assertOk();
});

it('reacciona al cambio de nodo seleccionado sin romper', function (): void {
    $record = WarehouseLocationRecord::factory()->create();

    Livewire::test(WarehouseCockpit::class)
        ->set('nodeId', (string) $record->node_id)
        ->assertOk()
        ->set('nodeId', '')
        ->assertOk();
});

it('bloquea el acceso a un rol de campo', function (): void {
    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    expect(WarehouseCockpit::canAccess())->toBeFalse();
});

it('deja ver el cockpit a la oficina', function (): void {
    expect(WarehouseCockpit::canAccess())->toBeTrue();
});
