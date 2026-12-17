<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages\CreateSupplier;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages\EditSupplier;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages\ListSuppliers;

/**
 * Cobertura de los recursos Filament de Procurement (Patrón B del brief): montar cada página Livewire
 * ejecuta table()/form()/infolist() del recurso, y disparar las acciones de fila simples (sin formulario)
 * ejecuta sus cierres `->action()`, que despachan los comandos CQRS. Las acciones con formulario
 * (editLines/receive) solo se montan: su efecto ya lo cubren los tests HTTP. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    // Fuera de HTTP hay que fijar el panel actual a mano para que los recursos resuelvan su contexto.
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

// --- SupplierResource ------------------------------------------------------------------------------

it('renderiza el listado, creación y edición de proveedores', function (): void {
    $record = SupplierRecord::factory()->create();

    Livewire::test(ListSuppliers::class)->assertOk();
    Livewire::test(CreateSupplier::class)->assertOk();
    Livewire::test(EditSupplier::class, ['record' => (string) $record->getKey()])->assertOk();
});

it('suspende y activa un proveedor desde las acciones de fila del recurso', function (): void {
    $active = SupplierRecord::factory()->create(['status' => 'active']);

    Livewire::test(ListSuppliers::class)
        ->callTableAction('suspend', (string) $active->getKey());
    expect(SupplierRecord::query()->whereKey($active->getKey())->value('status'))->toBe('suspended');

    Livewire::test(ListSuppliers::class)
        ->callTableAction('activate', (string) $active->getKey());
    expect(SupplierRecord::query()->whereKey($active->getKey())->value('status'))->toBe('active');
});

// --- PurchaseOrderResource -------------------------------------------------------------------------

it('renderiza el listado, creación y vista de órdenes de compra', function (): void {
    $record = PurchaseOrderRecord::factory()->create();

    Livewire::test(ListPurchaseOrders::class)->assertOk();
    Livewire::test(CreatePurchaseOrder::class)->assertOk();
    Livewire::test(ViewPurchaseOrder::class, ['record' => (string) $record->getKey()])->assertOk();
});

it('aprueba una orden en borrador desde la acción de fila del recurso', function (): void {
    $record = PurchaseOrderRecord::factory()->create(['status' => 'draft']);

    Livewire::test(ListPurchaseOrders::class)
        ->callTableAction('approve', (string) $record->getKey());

    expect(PurchaseOrderRecord::query()->whereKey($record->getKey())->value('status'))->toBe('approved');
});

it('cancela una orden en borrador desde la acción de fila del recurso', function (): void {
    $record = PurchaseOrderRecord::factory()->create(['status' => 'draft']);

    Livewire::test(ListPurchaseOrders::class)
        ->callTableAction('cancel', (string) $record->getKey());

    expect(PurchaseOrderRecord::query()->whereKey($record->getKey())->value('status'))->toBe('cancelled');
});
