<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\DispatchHub;
use App\Filament\Pages\InboundSupplyHub;
use App\Filament\Pages\WarehouseHub;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource;

// Hubs de sección del grupo «Move goods»: Despacho, Almacén y Recepción & abastecimiento. Reemplazan ~30 ítems
// sueltos del menú por pocas tarjetas de tarea grandes, filtradas por permiso. Solo presentación.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza los tres hubs de Move goods', function (): void {
    Livewire::test(DispatchHub::class)->assertOk();
    Livewire::test(WarehouseHub::class)->assertOk();
    Livewire::test(InboundSupplyHub::class)->assertOk();
});

it('cada hub ofrece tarjetas de tarea para un admin', function (): void {
    expect(Livewire::test(DispatchHub::class)->instance()->cards())->not->toBeEmpty()
        ->and(Livewire::test(WarehouseHub::class)->instance()->cards())->not->toBeEmpty()
        ->and(Livewire::test(InboundSupplyHub::class)->instance()->cards())->not->toBeEmpty();
});

it('gatea el hub de recepción a oficina, pero despacho y almacén quedan abiertos a roles de campo', function (): void {
    // Recepción & abastecimiento es área de oficina (OfficeOnly).
    expect(InboundSupplyHub::canAccess())->toBeTrue();

    // Despacho y almacén también los operan roles de campo: el hub se ve y cada tarjeta se filtra sola.
    expect(DispatchHub::canAccess())->toBeTrue()
        ->and(WarehouseHub::canAccess())->toBeTrue();

    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    expect(InboundSupplyHub::canAccess())->toBeFalse();
});

it('los recursos tucados ya no se registran en el menú (se alcanzan por su hub)', function (): void {
    expect(ShipmentResource::shouldRegisterNavigation())->toBeFalse()
        ->and(WarehouseLocationResource::shouldRegisterNavigation())->toBeFalse()
        ->and(BondedEntryResource::shouldRegisterNavigation())->toBeFalse();
});
