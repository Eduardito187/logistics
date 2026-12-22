<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\Agenda;
use App\Filament\Pages\Analytics;
use App\Filament\Pages\CatalogSalesHub;
use App\Filament\Pages\ControlTower;
use App\Filament\Pages\CoverageMap;
use App\Filament\Pages\CustomerCareHub;
use App\Filament\Pages\CustomersDirectory;
use App\Filament\Pages\DemandForecasts;
use App\Filament\Pages\DispatchGuide;
use App\Filament\Pages\DispatchHub;
use App\Filament\Pages\DispatchTimeline;
use App\Filament\Pages\EventLog;
use App\Filament\Pages\FleetHub;
use App\Filament\Pages\InboundSupplyHub;
use App\Filament\Pages\IntegrationsHub;
use App\Filament\Pages\KpiDashboard;
use App\Filament\Pages\NeedsAttention;
use App\Filament\Pages\NetworkGraph;
use App\Filament\Pages\NetworkHub;
use App\Filament\Pages\NodeMap;
use App\Filament\Pages\NumbersHub;
use App\Filament\Pages\OrderPipeline;
use App\Filament\Pages\PartnersDirectory;
use App\Filament\Pages\PersonnelDirectory;
use App\Filament\Pages\PlanGuide;
use App\Filament\Pages\ReceiveGuide;
use App\Filament\Pages\Reports;
use App\Filament\Pages\SettlementsCockpit;
use App\Filament\Pages\ShipmentPipeline;
use App\Filament\Pages\StockDriftPanel;
use App\Filament\Pages\StockReconciliation;
use App\Filament\Pages\TransportManagement;
use App\Filament\Pages\Truck3DLoad;
use App\Filament\Pages\Warehouse3DTwin;
use App\Filament\Pages\WarehouseHub;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Render-smoke de las páginas custom del panel admin: montar cada página ejecuta sus closures de datos
 * (tablas, formularios, widgets, lecturas del cockpit), cubriendo el grueso de su lógica server-side. El
 * admin llega a todo. Las escenas 3D/JS corren en el browser (acá solo se cubre el mount PHP).
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();
});

it('renderiza la página del admin sin romper', function (string $page): void {
    Livewire::test($page)->assertOk();
})->with([
    'Agenda' => Agenda::class,
    'Analytics' => Analytics::class,
    'CatalogSalesHub' => CatalogSalesHub::class,
    'ControlTower' => ControlTower::class,
    'CoverageMap' => CoverageMap::class,
    'CustomerCareHub' => CustomerCareHub::class,
    'CustomersDirectory' => CustomersDirectory::class,
    'DemandForecasts' => DemandForecasts::class,
    'DispatchGuide' => DispatchGuide::class,
    'DispatchHub' => DispatchHub::class,
    'DispatchTimeline' => DispatchTimeline::class,
    'EventLog' => EventLog::class,
    'FleetHub' => FleetHub::class,
    'InboundSupplyHub' => InboundSupplyHub::class,
    'IntegrationsHub' => IntegrationsHub::class,
    'KpiDashboard' => KpiDashboard::class,
    'NeedsAttention' => NeedsAttention::class,
    'NetworkGraph' => NetworkGraph::class,
    'NetworkHub' => NetworkHub::class,
    'NodeMap' => NodeMap::class,
    'NumbersHub' => NumbersHub::class,
    'OrderPipeline' => OrderPipeline::class,
    'PartnersDirectory' => PartnersDirectory::class,
    'PersonnelDirectory' => PersonnelDirectory::class,
    'PlanGuide' => PlanGuide::class,
    'ReceiveGuide' => ReceiveGuide::class,
    'Reports' => Reports::class,
    'SettlementsCockpit' => SettlementsCockpit::class,
    'ShipmentPipeline' => ShipmentPipeline::class,
    'StockDriftPanel' => StockDriftPanel::class,
    'StockReconciliation' => StockReconciliation::class,
    'TransportManagement' => TransportManagement::class,
    'Truck3DLoad' => Truck3DLoad::class,
    'Warehouse3DTwin' => Warehouse3DTwin::class,
    'WarehouseHub' => WarehouseHub::class,
]);
