<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\CreateProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\ListProductBarcodes;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\ViewProductBarcode;

/**
 * Cobertura de la Resource Filament del mapeo código de barras → SKU (grupo Network). Montar el listado
 * ejecuta table(), la vista de detalle el infolist, y el alta el formulario. Corre contra logistics_test;
 * skip sin PostgreSQL.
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

it('renderiza el listado de códigos de barras', function (): void {
    WarehouseProductBarcodeRecord::factory()->create();

    Livewire::test(ListProductBarcodes::class)->assertOk();
});

it('renderiza el formulario de alta', function (): void {
    Livewire::test(CreateProductBarcode::class)->assertOk();
});

it('renderiza la vista de detalle de un mapeo', function (): void {
    $record = WarehouseProductBarcodeRecord::factory()->create();

    Livewire::test(ViewProductBarcode::class, ['record' => $record->getKey()])->assertOk();
});
