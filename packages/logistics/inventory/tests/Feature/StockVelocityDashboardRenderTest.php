<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Inventory\Application\Command\PickStock\PickStock;
use Logistics\Inventory\Application\Command\ReceiveStock\ReceiveStock;
use Logistics\Inventory\Application\Command\ReserveStock\ReserveStock;
use Logistics\Inventory\Infrastructure\Persistence\Eloquent\Model\InventoryLotRecord;
use Logistics\Inventory\Presentation\Filament\Pages\StockVelocityDashboard;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del cockpit Filament "Stock velocity (ABC)" (solo lectura). Montar la página ejecuta
 * getViewData() → GetSkuVelocity (agregación del ledger + clasificación ABC) y renderiza la tabla con los
 * badges. Corre contra logistics_test; skip sin PostgreSQL.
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

it('renderiza el tablero de velocidad vacío sin romper', function (): void {
    Livewire::test(StockVelocityDashboard::class)->assertOk();
});

it('renderiza el tablero de velocidad con salidas reales y aplica el filtro de rango', function (): void {
    $warehouse = Uuid::generate()->value;

    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->dispatch(new ReceiveStock(warehouseId: $warehouse, sku: 'VEL-RENDER-1', quantity: 100));
    /** @var InventoryLotRecord $lot */
    $lot = InventoryLotRecord::query()->where('warehouse_id', $warehouse)->where('sku', 'VEL-RENDER-1')->firstOrFail();
    $bus->dispatch(new ReserveStock(lotId: (string) $lot->getKey(), quantity: 40));
    $bus->dispatch(new PickStock(lotId: (string) $lot->getKey(), quantity: 40));

    Livewire::test(StockVelocityDashboard::class)
        ->assertOk()
        ->set('warehouseId', $warehouse)
        ->set('from', date('Y-m-d', strtotime('-7 days')))
        ->set('to', date('Y-m-d'))
        ->assertOk()
        ->assertSee('VEL-RENDER-1');
});
