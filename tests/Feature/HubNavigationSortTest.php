<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\AccessControlHub;
use App\Filament\Pages\CatalogSalesHub;
use App\Filament\Pages\CustomerCareHub;
use App\Filament\Pages\DispatchHub;
use App\Filament\Pages\FleetHub;
use App\Filament\Pages\InboundSupplyHub;
use App\Filament\Pages\IntegrationsHub;
use App\Filament\Pages\KpiDashboard;
use App\Filament\Pages\NetworkHub;
use App\Filament\Pages\NotificationsSettingsHub;
use App\Filament\Pages\NumbersHub;
use App\Filament\Pages\OrderPipeline;
use App\Filament\Pages\WarehouseHub;
use App\Models\User;
use Filament\Facades\Filament;
use Logistics\Execution\Presentation\Filament\Pages\LastMileBoard;
use Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;

// Ola 9 — Hubs 2.0: el menú debe mostrar cada hub LIDERANDO su grupo (arriba de los cockpits/recursos). La
// convención: los hubs van en la banda negativa [-14, -11] (líder del grupo en -14, los siguientes suben de a
// uno por orden de uso); los cockpits/recursos quedan en 0+. Así el hub siempre queda primero en su grupo.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('asigna a cada hub el sort esperado de la banda de hubs', function (int $expected, string $hub): void {
    expect($hub::getNavigationSort())->toBe($expected);
})->with([
    // Move goods: cuatro hubs ordenados por uso diario.
    'dispatch leads Move goods' => [-14, DispatchHub::class],
    'inbound second in Move goods' => [-13, InboundSupplyHub::class],
    'warehouse third in Move goods' => [-12, WarehouseHub::class],
    'network fourth in Move goods' => [-11, NetworkHub::class],
    // Orders & customers: dos hubs.
    'catalog leads Orders & customers' => [-14, CatalogSalesHub::class],
    'customer care second in Orders & customers' => [-13, CustomerCareHub::class],
    // Grupos de un solo hub: líder en -14.
    'fleet leads Fleet & people' => [-14, FleetHub::class],
    'numbers leads Numbers' => [-14, NumbersHub::class],
    // Settings: tres hubs.
    'access leads Settings' => [-14, AccessControlHub::class],
    'integrations second in Settings' => [-13, IntegrationsHub::class],
    'notifications third in Settings' => [-12, NotificationsSettingsHub::class],
]);

it('mantiene a todos los hubs en la banda negativa, debajo de cualquier cockpit (0+)', function (string $hub): void {
    $sort = $hub::getNavigationSort();

    expect($sort)->not->toBeNull()
        ->and($sort)->toBeLessThan(0);
})->with([
    DispatchHub::class,
    InboundSupplyHub::class,
    WarehouseHub::class,
    NetworkHub::class,
    CatalogSalesHub::class,
    CustomerCareHub::class,
    FleetHub::class,
    NumbersHub::class,
    AccessControlHub::class,
    IntegrationsHub::class,
    NotificationsSettingsHub::class,
]);

it('pone cada hub por encima de un cockpit visible de su propio grupo', function (string $hub, string $cockpit): void {
    // Mismo grupo: el cockpit debe compartir grupo con el hub (contrato de la prueba).
    expect($cockpit::getNavigationGroup())->toBe($hub::getNavigationGroup());

    // null = sin sort propio → Filament lo trata como 0; el hub (negativo) queda siempre primero.
    $hubSort = $hub::getNavigationSort() ?? 0;
    $cockpitSort = $cockpit::getNavigationSort() ?? 0;

    expect($hubSort)->toBeLessThan($cockpitSort);
})->with([
    'dispatch over last-mile board' => [DispatchHub::class, LastMileBoard::class],
    'catalog over order pipeline' => [CatalogSalesHub::class, OrderPipeline::class],
    'fleet over fleet cost dashboard' => [FleetHub::class, FleetCostDashboard::class],
    'numbers over KPI dashboard' => [NumbersHub::class, KpiDashboard::class],
    'access over configuration' => [AccessControlHub::class, Configuration::class],
]);

it('da a cada hub un ícono de navegación propio (sin dos hubs con el mismo)', function (): void {
    $hubs = [
        DispatchHub::class,
        InboundSupplyHub::class,
        WarehouseHub::class,
        NetworkHub::class,
        CatalogSalesHub::class,
        CustomerCareHub::class,
        FleetHub::class,
        NumbersHub::class,
        AccessControlHub::class,
        IntegrationsHub::class,
        NotificationsSettingsHub::class,
    ];

    $icons = array_map(static fn (string $hub): mixed => $hub::getNavigationIcon(), $hubs);

    // Todos presentes y sin repetidos: un ícono por concepto de hub.
    expect($icons)->not->toContain(null)
        ->and(array_unique($icons))->toHaveCount(count($hubs));
});
