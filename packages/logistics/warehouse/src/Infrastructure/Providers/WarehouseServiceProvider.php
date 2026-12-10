<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationRegistry;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocation;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocationHandler;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventory;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventoryHandler;
use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBins;
use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBinsHandler;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPickHandler;
use Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation\ConfirmWarehouseLiquidation;
use Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation\ConfirmWarehouseLiquidationHandler;
use Logistics\Warehouse\Application\Command\CreateLocation\CreateLocation;
use Logistics\Warehouse\Application\Command\CreateLocation\CreateLocationHandler;
use Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation\CreateWarehouseLiquidation;
use Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation\CreateWarehouseLiquidationHandler;
use Logistics\Warehouse\Application\Command\DeactivateLocation\DeactivateLocation;
use Logistics\Warehouse\Application\Command\DeactivateLocation\DeactivateLocationHandler;
use Logistics\Warehouse\Application\Command\LocateProduct\LocateProduct;
use Logistics\Warehouse\Application\Command\LocateProduct\LocateProductHandler;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStockHandler;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCountHandler;
use Logistics\Warehouse\Application\Command\RecordValuedReentry\RecordValuedReentry;
use Logistics\Warehouse\Application\Command\RecordValuedReentry\RecordValuedReentryHandler;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcodeHandler;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservation;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservationHandler;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePick;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePickHandler;
use Logistics\Warehouse\Application\Command\SetLocationGeometry\SetLocationGeometry;
use Logistics\Warehouse\Application\Command\SetLocationGeometry\SetLocationGeometryHandler;
use Logistics\Warehouse\Application\Command\SetLocationKind\SetLocationKind;
use Logistics\Warehouse\Application\Command\SetLocationKind\SetLocationKindHandler;
use Logistics\Warehouse\Application\Command\SetNodeLayout\SetNodeLayout;
use Logistics\Warehouse\Application\Command\SetNodeLayout\SetNodeLayoutHandler;
use Logistics\Warehouse\Application\Query\GetLocationInventory\GetLocationInventory;
use Logistics\Warehouse\Application\Query\GetLocationInventory\GetLocationInventoryHandler;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSkuHandler;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSku;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSkuHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayout;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayoutHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAt;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAtHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLiquidation\GetWarehouseLiquidation;
use Logistics\Warehouse\Application\Query\GetWarehouseLiquidation\GetWarehouseLiquidationHandler;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCounts;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCountsHandler;
use Logistics\Warehouse\Application\Query\ListLocationsByNode\ListLocationsByNode;
use Logistics\Warehouse\Application\Query\ListLocationsByNode\ListLocationsByNodeHandler;
use Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode\ListPhysicalOnHandByNode;
use Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode\ListPhysicalOnHandByNodeHandler;
use Logistics\Warehouse\Application\Query\ListWarehouseLiquidations\ListWarehouseLiquidations;
use Logistics\Warehouse\Application\Query\ListWarehouseLiquidations\ListWarehouseLiquidationsHandler;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcode;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcodeHandler;
use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAway;
use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAwayHandler;
use Logistics\Warehouse\Domain\Contract\CycleCountRepository;
use Logistics\Warehouse\Domain\Contract\LiquidationQueryStore;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Contract\ProductBarcodeRepository;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Contract\ValuationFactorCatalog;
use Logistics\Warehouse\Domain\Contract\ValuedReentryRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentLiquidationQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentCycleCountRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentLocationStockRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentNodeLayoutRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentProductBarcodeRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentValuedReentryRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLiquidationRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLocationRepository;
use Logistics\Warehouse\Infrastructure\Settings\SettingsValuationFactorCatalog;
use Logistics\Warehouse\Infrastructure\Slotting\CatalogSkuProfileProvider;
use Logistics\Warehouse\Presentation\Filament\Configuration\ValuationFactorsSection;

/**
 * Registro del bounded context Warehouse (WMS propio: maestro de ubicaciones e inventario por ubicación).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto.
 */
final class WarehouseServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        CreateLocation::class => CreateLocationHandler::class,
        ActivateLocation::class => ActivateLocationHandler::class,
        DeactivateLocation::class => DeactivateLocationHandler::class,
        LocateProduct::class => LocateProductHandler::class,
        AdjustLocationInventory::class => AdjustLocationInventoryHandler::class,
        // Put-away por escaneo del código de fábrica y conteo cíclico (OLA II / F10.1-F10.2).
        PutAwayScannedStock::class => PutAwayScannedStockHandler::class,
        RecordCycleCount::class => RecordCycleCountHandler::class,
        RegisterProductBarcode::class => RegisterProductBarcodeHandler::class,
        ReservePick::class => ReservePickHandler::class,
        ConfirmPick::class => ConfirmPickHandler::class,
        ReleasePickReservation::class => ReleasePickReservationHandler::class,
        // Gemelo 3D del almacén (OLA VI / F11.1-F11.3): geometría de bins, layout del nodo y slotting.
        SetLocationGeometry::class => SetLocationGeometryHandler::class,
        // Tipo físico del bin (estantería/estante/armario) para el gemelo 3D.
        SetLocationKind::class => SetLocationKindHandler::class,
        SetNodeLayout::class => SetNodeLayoutHandler::class,
        // Generador automático de grilla de bins (F11.1): coloca los bins sin coordenadas en una grilla.
        AutoLayoutNodeBins::class => AutoLayoutNodeBinsHandler::class,
        GetWarehouseLayout::class => GetWarehouseLayoutHandler::class,
        // Time-travel del gemelo 3D (frente A2): ocupación reconstruida a una fecha pasada desde el ledger.
        GetWarehouseLayoutAt::class => GetWarehouseLayoutAtHandler::class,
        SuggestBinForPutAway::class => SuggestBinForPutAwayHandler::class,
        // Valorización fraccional y liquidación de bodega (OLA 5.2).
        RecordValuedReentry::class => RecordValuedReentryHandler::class,
        CreateWarehouseLiquidation::class => CreateWarehouseLiquidationHandler::class,
        ConfirmWarehouseLiquidation::class => ConfirmWarehouseLiquidationHandler::class,
        ListLocationsByNode::class => ListLocationsByNodeHandler::class,
        GetLocationsForSku::class => GetLocationsForSkuHandler::class,
        GetLocationInventory::class => GetLocationInventoryHandler::class,
        GetPickPlanForSku::class => GetPickPlanForSkuHandler::class,
        ResolveBarcode::class => ResolveBarcodeHandler::class,
        ListCycleCounts::class => ListCycleCountsHandler::class,
        ListPhysicalOnHandByNode::class => ListPhysicalOnHandByNodeHandler::class,
        ListWarehouseLiquidations::class => ListWarehouseLiquidationsHandler::class,
        GetWarehouseLiquidation::class => GetWarehouseLiquidationHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(WarehouseLocationRepository::class, EloquentWarehouseLocationRepository::class);
        $this->app->bind(LocationStockRepository::class, EloquentLocationStockRepository::class);
        $this->app->bind(CycleCountRepository::class, EloquentCycleCountRepository::class);
        $this->app->bind(ProductBarcodeRepository::class, EloquentProductBarcodeRepository::class);
        $this->app->bind(WarehouseQueryStore::class, EloquentWarehouseQueryStore::class);

        // Gemelo 3D del almacén (OLA VI): layout espacial del nodo y perfil de SKU para el slotting (lee del
        // catálogo, cruce de solo lectura). La SlottingPolicy es un servicio de dominio sin dependencias
        // (el contenedor lo autoresuelve).
        $this->app->bind(NodeLayoutRepository::class, EloquentNodeLayoutRepository::class);
        $this->app->bind(SkuProfileProvider::class, CatalogSkuProfileProvider::class);

        // Valorización fraccional y liquidación de bodega (OLA 5.2): persistencia, lectura y catálogo
        // configurable de factores (leído de la configuración versionada de logistics/settings).
        $this->app->bind(ValuedReentryRepository::class, EloquentValuedReentryRepository::class);
        $this->app->bind(WarehouseLiquidationRepository::class, EloquentWarehouseLiquidationRepository::class);
        $this->app->bind(LiquidationQueryStore::class, EloquentLiquidationQueryStore::class);
        $this->app->bind(ValuationFactorCatalog::class, SettingsValuationFactorCatalog::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        // Vistas del contexto (el detalle de reingresos de una liquidación vive en resources/views).
        $this->loadViewsFrom(__DIR__.'/../../../resources/views', 'logistics-warehouse');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }

        // Sección de la pantalla «Configuration» (estilo Magento) que aporta Warehouse: el catálogo
        // configurable de factores de valorización. Se registra en el registro de settings sin que settings
        // conozca esta clave (cada contexto declara las suyas).
        $this->app->make(ConfigurationRegistry::class)->register(ValuationFactorsSection::class);
    }
}
