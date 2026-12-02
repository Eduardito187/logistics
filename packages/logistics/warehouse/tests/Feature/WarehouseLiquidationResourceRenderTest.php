<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLiquidationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseValuedReentryRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource\Pages\ListWarehouseLiquidations;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource\Pages\ViewWarehouseLiquidation;

/**
 * Cobertura de la Resource Filament de liquidaciones de bodega (grupo Network, OLA 5.2). Montar el listado
 * ejecuta table() y la acción de cabecera «Create liquidation»; montar la vista de detalle renderiza el
 * infolist y el detalle HTML de los reingresos consumidos (producto siempre «Nombre (SKU)»). Corre contra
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

it('renderiza el listado de liquidaciones', function (): void {
    WarehouseLiquidationRecord::factory()->create();
    WarehouseLiquidationRecord::factory()->confirmed()->create();

    Livewire::test(ListWarehouseLiquidations::class)->assertOk();
});

it('monta la acción de crear liquidación', function (): void {
    Livewire::test(ListWarehouseLiquidations::class)
        ->mountAction('create_liquidation')
        ->assertOk();
});

it('renderiza la vista de detalle con sus reingresos consumidos', function (): void {
    $liquidation = WarehouseLiquidationRecord::factory()->create();
    WarehouseValuedReentryRecord::factory()->count(2)->create([
        'liquidation_id' => $liquidation->getKey(),
        'node_id' => $liquidation->node_id,
        'status' => 'liquidated',
    ]);

    Livewire::test(ViewWarehouseLiquidation::class, ['record' => $liquidation->getKey()])->assertOk();
});
