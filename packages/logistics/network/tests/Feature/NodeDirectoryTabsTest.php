<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Network\Application\Command\RegisterNode\RegisterNodeCommand;
use Logistics\Network\Domain\Contract\NodeRepository;
use Logistics\Network\Domain\ValueObject\NodeCode;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Network\Presentation\Filament\Resources\NodeResource\Pages\ListNodes;
use Logistics\Shared\Application\Command\CommandBus;

// Directorio de nodos SEGMENTADO por familia de tipo (tiendas / CDs / puntos de recojo / almacenes / hubs):
// no todo mezclado en una lista plana. Cada pestaña filtra por sus tipos.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

function tabsRegisterNode(string $code, string $type): NodeRecord
{
    app(CommandBus::class)->dispatch(new RegisterNodeCommand($code, 'Nodo '.$code, $type, -16.5, -68.15, 'la_paz'));

    /** @var NodeRepository $nodes */
    $nodes = app(NodeRepository::class);
    $node = $nodes->findByCode(NodeCode::fromString($code));
    $id = $node?->id()->toString() ?? throw new RuntimeException("nodo no encontrado: {$code}");

    return NodeRecord::findOrFail($id);
}

it('expone pestañas por familia de nodo', function (): void {
    $tabs = Livewire::test(ListNodes::class)->instance()->getTabs();

    expect(array_keys($tabs))->toMatchArray(['all', 'stores', 'distribution_centers', 'pickup_points', 'warehouses', 'hubs']);
});

it('la pestaña Tiendas muestra solo tiendas, no el centro de distribución', function (): void {
    $store = tabsRegisterNode('ST-'.random_int(1000, 9999), 'store');
    $dc = tabsRegisterNode('DC-'.random_int(1000, 9999), 'distribution_center');
    $pickup = tabsRegisterNode('PU-'.random_int(1000, 9999), 'pickup_point');

    Livewire::test(ListNodes::class)
        ->set('activeTab', 'stores')
        ->assertCanSeeTableRecords([$store])
        ->assertCanNotSeeTableRecords([$dc, $pickup]);
});

it('la pestaña Puntos de recojo aísla los puntos de recojo', function (): void {
    $store = tabsRegisterNode('ST-'.random_int(1000, 9999), 'store');
    $pickup = tabsRegisterNode('PU-'.random_int(1000, 9999), 'pickup_point');

    Livewire::test(ListNodes::class)
        ->set('activeTab', 'pickup_points')
        ->assertCanSeeTableRecords([$pickup])
        ->assertCanNotSeeTableRecords([$store]);
});
