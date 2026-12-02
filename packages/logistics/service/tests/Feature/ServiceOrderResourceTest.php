<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Logistics\Service\Application\Command\CreateServiceOrder\CreateServiceOrder;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrder;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource\Pages\ListServiceOrders;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource\Pages\ViewServiceOrder;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Cobertura del admin Filament de órdenes de servicio (ServiceOrderResource + páginas ListServiceOrders y
 * ViewServiceOrder). Montar las páginas Livewire ejecuta table()/infolist()/getTabs(), las columnas
 * calculadas (técnico legible, tipo, estado con color) y las acciones del ciclo. El form de una acción
 * Filament v4 no es driveable por callAction(data:): se monta para cubrir su schema y el efecto se verifica
 * despachando el comando real por el bus. Skip sin stack booteado.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->admin = $admin;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere el stack de Laravel booteado dentro de los containers.',
);

/**
 * Crea una orden de servicio para los renders y las acciones.
 */
function serviceResourceSeed(string $status = 'scheduled', ?string $technicianId = null, string $type = 'install'): ServiceOrderRecord
{
    return ServiceOrderRecord::factory()->create([
        'status' => $status,
        'type' => $type,
        'technician_id' => $technicianId,
    ]);
}

it('renderiza el listado con órdenes en todos los estados y sus segmentos', function (): void {
    serviceResourceSeed('scheduled', (string) $this->admin->getKey());
    serviceResourceSeed('on_site', (string) $this->admin->getKey());
    serviceResourceSeed('resolved');
    serviceResourceSeed('rescheduled');
    serviceResourceSeed('cancelled');

    Livewire::test(ListServiceOrders::class)->assertOk();
});

it('expone un segmento por estado del ciclo', function (): void {
    serviceResourceSeed('scheduled');

    $tabs = Livewire::test(ListServiceOrders::class)->instance()->getTabs();

    expect($tabs)->toHaveKey('all')
        ->and($tabs)->toHaveKey('scheduled')
        ->and($tabs)->toHaveKey('on_site')
        ->and($tabs)->toHaveKey('resolved')
        ->and($tabs)->toHaveKey('rescheduled')
        ->and($tabs)->toHaveKey('cancelled');
});

it('renderiza la ficha de una orden de servicio', function (): void {
    $record = serviceResourceSeed('scheduled', (string) $this->admin->getKey());

    Livewire::test(ViewServiceOrder::class, ['record' => $record->getKey()])->assertOk();
});

it('marca en sitio desde la acción de fila de una orden agendada con técnico', function (): void {
    $record = serviceResourceSeed('scheduled', (string) $this->admin->getKey());

    Livewire::test(ListServiceOrders::class)
        ->callTableAction('markOnSite', $record->getKey())
        ->assertOk();

    expect(DB::table('service_orders')->where('id', $record->getKey())->value('status'))->toBe('on_site');
});

it('agenda una orden nueva por el CommandBus', function (): void {
    app(CommandBus::class)->dispatch(new CreateServiceOrder(
        type: 'install',
        customerName: 'New Customer',
        address: 'Calle Nueva 1',
        scheduledDate: now()->addDay()->format('Y-m-d'),
        window: 'morning',
    ));

    expect(DB::table('service_orders')->where('customer_name', 'New Customer')->exists())->toBeTrue();
});

it('resuelve una orden en sitio por el CommandBus', function (): void {
    $record = serviceResourceSeed('on_site', (string) $this->admin->getKey());
    $record->update(['evidence_photos' => null]);

    app(CommandBus::class)->dispatch(new ResolveServiceOrder(
        serviceOrderId: (string) $record->getKey(),
        photoUrls: ['https://cdn.test/pod.jpg'],
        checklist: [['label' => 'Works', 'passed' => true, 'note' => null]],
    ));

    expect(DB::table('service_orders')->where('id', $record->getKey())->value('status'))->toBe('resolved')
        ->and(DB::table('service_order_evidence')->where('service_order_id', $record->getKey())->count())->toBe(1);
});

it('expone el mapa de estados del recurso', function (): void {
    $options = ServiceOrderResource::statusOptions();

    expect($options)->toHaveKey('scheduled')
        ->and($options)->toHaveKey('on_site')
        ->and($options)->toHaveKey('resolved');
});
