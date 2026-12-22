<?php

declare(strict_types=1);

namespace App\Filament\Navigation;

use App\Filament\Concerns\TuckedUnderHub;
use App\Filament\Pages\AccessControlHub;
use App\Filament\Pages\Agenda;
use App\Filament\Pages\Analytics;
use App\Filament\Pages\CatalogSalesHub;
use App\Filament\Pages\CoverageMap;
use App\Filament\Pages\CustomerCareHub;
use App\Filament\Pages\CustomerProfile;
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
use App\Filament\Pages\NotificationsSettingsHub;
use App\Filament\Pages\NumbersHub;
use App\Filament\Pages\OrderPipeline;
use App\Filament\Pages\PartnersDirectory;
use App\Filament\Pages\PersonnelDirectory;
use App\Filament\Pages\PlanGuide;
use App\Filament\Pages\ReceiveGuide;
use App\Filament\Pages\Reports;
use App\Filament\Pages\SectionHubPage;
use App\Filament\Pages\SettlementsCockpit;
use App\Filament\Pages\ShipmentPipeline;
use App\Filament\Pages\StockDriftPanel;
use App\Filament\Pages\StockReconciliation;
use App\Filament\Pages\TransportManagement;
use App\Filament\Pages\Truck3DLoad;
use App\Filament\Pages\Warehouse3DTwin;
use App\Filament\Pages\WarehouseHub;
use App\Filament\Resources\AppOutboxFailureResource;
use Commerce\Accounts\Presentation\Filament\Resources\BusinessAccountResource;
use Commerce\Catalog\Presentation\Filament\Resources\ProductResource;
use Commerce\Orders\Presentation\Filament\Resources\OrderResource;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Logistics\Access\Presentation\Filament\Resources\AuditLogResource;
use Logistics\Access\Presentation\Filament\Resources\IntegrationTokenResource;
use Logistics\Access\Presentation\Filament\Resources\PermissionResource;
use Logistics\Access\Presentation\Filament\Resources\RoleResource;
use Logistics\Capacity\Presentation\Filament\Pages\DispatchCalendar;
use Logistics\Compensation\Presentation\Filament\Resources\CompensationCaseResource;
use Logistics\Compensation\Presentation\Filament\Resources\VoucherResource;
use Logistics\Coverage\Presentation\Filament\Resource\ZoneResource;
use Logistics\Customs\Presentation\Filament\Pages\ImportsCockpit;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource;
use Logistics\Execution\Presentation\Filament\Pages\LastMileBoard;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource;
use Logistics\Fleet\Presentation\Filament\Pages\DriverHistory;
use Logistics\Fleet\Presentation\Filament\Resources\ChecklistTemplateResource;
use Logistics\Fleet\Presentation\Filament\Resources\VehicleResource;
use Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard;
use Logistics\FleetOps\Presentation\Filament\Resources\FuelPriceResource;
use Logistics\Inbound\Presentation\Filament\Pages\InboundBoard;
use Logistics\Inbound\Presentation\Filament\Pages\ReceivingCalendar;
use Logistics\Inventory\Presentation\Filament\Pages\StockVelocityDashboard;
use Logistics\Inventory\Presentation\Filament\Resources\StockOnHandResource;
use Logistics\Labels\Presentation\Filament\Resources\PrinterResource;
use Logistics\Network\Presentation\Filament\Resources\LegResource;
use Logistics\Network\Presentation\Filament\Resources\NodeResource;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTemplateResource;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTypeRuleResource;
use Logistics\Notifications\Presentation\Filament\Resources\NotificationResource;
use Logistics\Outbox\Presentation\Filament\Resources\OutboxMessageResource;
use Logistics\Planning\Presentation\Filament\PlanResource;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource;
use Logistics\Returns\Presentation\Filament\Resources\ReturnResource;
use Logistics\SapConnector\Presentation\Filament\Resources\MaterialMappingResource;
use Logistics\SapConnector\Presentation\Filament\Resources\SapNotificationResource;
use Logistics\SapConnector\Presentation\Filament\Resources\StockTransferResource;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;
use Logistics\Settings\Presentation\Filament\Resources\SettingVersionResource;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource;
use Logistics\Telemetry\Presentation\Filament\Pages\LiveFleetMap;
use Logistics\Telemetry\Presentation\Filament\Resources\GeofenceResource;
use Logistics\Tracking\Presentation\Filament\Resources\SatisfactionSurveyResource;
use Logistics\Tracking\Presentation\Filament\Resources\ShipmentTrackingResource;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource;
use Logistics\Warehouse\Presentation\Filament\Pages\AutoSlottingPlanner;
use Logistics\Warehouse\Presentation\Filament\Pages\CycleCount;
use Logistics\Warehouse\Presentation\Filament\Pages\PickingWorklist;
use Logistics\Warehouse\Presentation\Filament\Pages\PutAwayScan;
use Logistics\Warehouse\Presentation\Filament\Pages\WarehouseCockpit;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource;
use Throwable;

/**
 * Mapa único hub de sección → sus páginas/recursos hijos (los que el hub ofrece como tarjetas de tarea y
 * que están «tucados» fuera del menú global). Es la ÚNICA fuente de la relación padre↔hijo del admin y
 * alimenta dos cosas:
 *
 *   1. Estado ACTIVO del menú: cuando se entra a un hijo (p. ej. el Calendario de recepción), el ítem del
 *      hub padre (p. ej. «Receiving & supply») queda resaltado y su grupo abierto — porque el patrón de ruta
 *      activa del hub incluye las rutas de sus hijos (ver {@see SectionHubPage}).
 *   2. BREADCRUMBS de las páginas hijas: el trait {@see TuckedUnderHub} arma el rastro
 *      «Grupo → Hub → Página» usando este mapa, para saber siempre dónde se está.
 *
 * Mantener en sync con las tarjetas de cada hub (su `cards()`). Es solo navegación/presentación: no toca
 * dominio y es tolerante (una clase ausente o sin ruta se ignora, nunca rompe el menú).
 */
final class SectionHubMap
{
    /**
     * Hub (class-string) → lista de hijos (class-string de Page o Resource de Filament).
     *
     * @var array<class-string<SectionHubPage>, list<class-string>>
     */
    private const MAP = [
        DispatchHub::class => [
            LastMileBoard::class,
            DispatchTimeline::class,
            DispatchCalendar::class,
            ShipmentPipeline::class,
            PlanResource::class,
            ShipmentResource::class,
            Agenda::class,
            NeedsAttention::class,
            ServiceOrderResource::class,
            CashSessionResource::class,
            CoverageMap::class,
            NetworkGraph::class,
            DispatchGuide::class,
            PlanGuide::class,
        ],
        InboundSupplyHub::class => [
            InboundBoard::class,
            ReceivingCalendar::class,
            PurchaseOrderResource::class,
            SupplierResource::class,
            CollectionOrderResource::class,
            SupplyOrderResource::class,
            BondedEntryResource::class,
            ImportsCockpit::class,
            DemandForecasts::class,
            ReceiveGuide::class,
        ],
        WarehouseHub::class => [
            WarehouseCockpit::class,
            StockOnHandResource::class,
            WarehouseLocationResource::class,
            ProductBarcodeResource::class,
            WarehouseLiquidationResource::class,
            CycleCount::class,
            PutAwayScan::class,
            PickingWorklist::class,
            StockVelocityDashboard::class,
            Warehouse3DTwin::class,
            Truck3DLoad::class,
            AutoSlottingPlanner::class,
        ],
        CatalogSalesHub::class => [
            OrderResource::class,
            OrderPipeline::class,
            ProductResource::class,
            BusinessAccountResource::class,
            CustomersDirectory::class,
            PartnersDirectory::class,
            CustomerProfile::class,
        ],
        CustomerCareHub::class => [
            ShipmentTrackingResource::class,
            CompensationCaseResource::class,
            VoucherResource::class,
            ReturnResource::class,
            SatisfactionSurveyResource::class,
        ],
        FleetHub::class => [
            LiveFleetMap::class,
            FleetCostDashboard::class,
            VehicleResource::class,
            PersonnelDirectory::class,
            TransportManagement::class,
            FuelPriceResource::class,
            GeofenceResource::class,
            DriverHistory::class,
        ],
        NetworkHub::class => [
            NodeResource::class,
            LegResource::class,
            ZoneResource::class,
            NodeMap::class,
        ],
        NumbersHub::class => [
            KpiDashboard::class,
            Analytics::class,
            Reports::class,
            SettlementsCockpit::class,
            StockReconciliation::class,
            StockDriftPanel::class,
        ],
        AccessControlHub::class => [
            RoleResource::class,
            PermissionResource::class,
            IntegrationTokenResource::class,
            AuditLogResource::class,
        ],
        NotificationsSettingsHub::class => [
            MessageTemplateResource::class,
            MessageTypeRuleResource::class,
            NotificationResource::class,
            PrinterResource::class,
            ChecklistTemplateResource::class,
            FailureReasonResource::class,
        ],
        IntegrationsHub::class => [
            Configuration::class,
            MaterialMappingResource::class,
            SapNotificationResource::class,
            StockTransferResource::class,
            OutboxMessageResource::class,
            EventLog::class,
            AppOutboxFailureResource::class,
            SettingVersionResource::class,
        ],
    ];

    /**
     * Hijos (class-string) de un hub de sección.
     *
     * @param  class-string<SectionHubPage> $hub
     * @return list<class-string>
     */
    public static function childrenOf(string $hub): array
    {
        return self::MAP[$hub] ?? [];
    }

    /**
     * Hub padre (class-string) de una página/recurso hijo, o null si no cuelga de ningún hub.
     *
     * @param  class-string                        $child
     * @return class-string<SectionHubPage> | null
     */
    public static function parentOf(string $child): ?string
    {
        foreach (self::MAP as $hub => $children) {
            if (in_array($child, $children, true)) {
                return $hub;
            }
        }

        return null;
    }

    /**
     * Patrones de ruta que dejan ACTIVO al hub: su propia ruta más la de cada hijo. Así entrar a cualquier
     * hijo tucado mantiene resaltado el hub y abierto su grupo. Se pasa tal cual a `request()->routeIs()`.
     *
     * @param  class-string<SectionHubPage> $hub
     * @return list<string>
     */
    public static function activeRoutePatternsFor(string $hub): array
    {
        $patterns = [];

        $own = self::routePattern($hub);
        if ($own !== null) {
            $patterns[] = $own;
        }

        foreach (self::childrenOf($hub) as $child) {
            $pattern = self::routePattern($child);
            if ($pattern !== null && !in_array($pattern, $patterns, true)) {
                $patterns[] = $pattern;
            }
        }

        return $patterns;
    }

    /**
     * Patrón de ruta de una página (su route name) o recurso (su base name + `.*`). Null si la clase no
     * existe o no es una página/recurso de Filament con ruta. Tolerante: cualquier error devuelve null.
     *
     * @param class-string $class
     */
    private static function routePattern(string $class): ?string
    {
        if (!class_exists($class)) {
            return null;
        }

        try {
            if (is_a($class, Page::class, true)) {
                return $class::getRouteName();
            }

            if (is_a($class, Resource::class, true)) {
                return $class::getRouteBaseName().'.*';
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
