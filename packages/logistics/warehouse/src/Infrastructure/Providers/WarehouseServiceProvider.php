<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Providers;

use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\ServiceProvider;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationRegistry;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocation;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocationHandler;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventory;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventoryHandler;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMove;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMoveHandler;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\ApproveSlottingMovesHandler;
use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBins;
use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBinsHandler;
use Logistics\Warehouse\Application\Command\BuildWarehouseFromBlueprint\BuildWarehouseFromBlueprint;
use Logistics\Warehouse\Application\Command\BuildWarehouseFromBlueprint\BuildWarehouseFromBlueprintHandler;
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
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservations;
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservationsHandler;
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
use Logistics\Warehouse\Application\Command\TransferStock\TransferStock;
use Logistics\Warehouse\Application\Command\TransferStock\TransferStockHandler;
use Logistics\Warehouse\Application\Contract\LocationNodeReader;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\GetAutoSlottingPlan;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\GetAutoSlottingPlanHandler;
use Logistics\Warehouse\Application\Query\GetSlottingSavings\GetSlottingSavings;
use Logistics\Warehouse\Application\Query\GetSlottingSavings\GetSlottingSavingsHandler;
use Logistics\Warehouse\Application\Service\AutoSlottingAutoApplier;
use Logistics\Warehouse\Application\Query\GetLocationInventory\GetLocationInventory;
use Logistics\Warehouse\Application\Query\GetLocationInventory\GetLocationInventoryHandler;
use Logistics\Warehouse\Application\Query\GetLocationNode\GetLocationNode;
use Logistics\Warehouse\Application\Query\GetLocationNode\GetLocationNodeHandler;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSkuHandler;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSku;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSkuHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseAnomalies\GetWarehouseAnomalies;
use Logistics\Warehouse\Application\Query\GetWarehouseAnomalies\GetWarehouseAnomaliesHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayout;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayoutHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAt;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAtHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLiquidation\GetWarehouseLiquidation;
use Logistics\Warehouse\Application\Query\GetWarehouseLiquidation\GetWarehouseLiquidationHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseNarration\GetWarehouseNarration;
use Logistics\Warehouse\Application\Query\GetWarehouseNarration\GetWarehouseNarrationHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseScene\GetWarehouseScene;
use Logistics\Warehouse\Application\Query\GetWarehouseScene\GetWarehouseSceneHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf\GetWarehouseSceneGltf;
use Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf\GetWarehouseSceneGltfHandler;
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
use Logistics\Warehouse\Application\Query\SimulateAisleCongestion\SimulateAisleCongestion;
use Logistics\Warehouse\Application\Query\SimulateAisleCongestion\SimulateAisleCongestionHandler;
use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAway;
use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAwayHandler;
use Logistics\Warehouse\Domain\Contract\BinCapacityReader;
use Logistics\Warehouse\Domain\Contract\CycleCountRepository;
use Logistics\Warehouse\Domain\Contract\LiquidationQueryStore;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;
use Logistics\Warehouse\Domain\Contract\ProductBarcodeRepository;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Contract\SlottingApplicationLedger;
use Logistics\Warehouse\Domain\Contract\SlottingSavingsReader;
use Logistics\Warehouse\Domain\Contract\StockTransferRepository;
use Logistics\Warehouse\Domain\Contract\ValuationFactorCatalog;
use Logistics\Warehouse\Domain\Contract\ValuedReentryRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Console\AutoApplySlottingCommand;
use Logistics\Warehouse\Infrastructure\Console\BackfillWarehouseStockSnapshotsCommand;
use Logistics\Warehouse\Infrastructure\Console\BuildWarehouseStockSnapshotsCommand;
use Logistics\Warehouse\Infrastructure\Dispatch\BarcodeMappingReconciler;
use Logistics\Warehouse\Infrastructure\Dispatch\DbBarcodeMappingReconciler;
use Logistics\Warehouse\Infrastructure\Outbox\WarehouseLayoutCacheInvalidator;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\CachedWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentBinCapacityReader;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentLiquidationQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentCycleCountRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentLocationStockRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentNodeLayoutRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentPickReservationRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentProductBarcodeRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentSlottingApplicationLedger;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentStockTransferRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentValuedReentryRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLiquidationRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLocationRepository;
use Logistics\Warehouse\Infrastructure\ReadModel\DbLocationNodeReader;
use Logistics\Warehouse\Infrastructure\ReadModel\WarehouseLayoutCache;
use Logistics\Warehouse\Infrastructure\Realtime\WarehouseSceneRealtimeObserver;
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
        // Barrido de reservas de pick vencidas (W-021): lo dispara el scheduler (snippet al coordinador).
        ReleaseExpiredPickReservations::class => ReleaseExpiredPickReservationsHandler::class,
        // Transferencia de stock entre ubicaciones (W-004/W-089): inter-bin / inter-nodo, doble asiento.
        TransferStock::class => TransferStockHandler::class,
        // Gemelo 3D del almacén (OLA VI / F11.1-F11.3): geometría de bins, layout del nodo y slotting.
        SetLocationGeometry::class => SetLocationGeometryHandler::class,
        // Tipo físico del bin (estantería/estante/armario) para el gemelo 3D.
        SetLocationKind::class => SetLocationKindHandler::class,
        SetNodeLayout::class => SetNodeLayoutHandler::class,
        // Generador automático de grilla de bins (F11.1): coloca los bins sin coordenadas en una grilla.
        AutoLayoutNodeBins::class => AutoLayoutNodeBinsHandler::class,
        // Diseñador visual del almacén (vista de planta): materializa el plano dibujado en ubicaciones reales.
        BuildWarehouseFromBlueprint::class => BuildWarehouseFromBlueprintHandler::class,
        GetWarehouseLayout::class => GetWarehouseLayoutHandler::class,
        // Time-travel del gemelo 3D (frente A2): ocupación reconstruida a una fecha pasada desde el ledger.
        GetWarehouseLayoutAt::class => GetWarehouseLayoutAtHandler::class,
        // Escena del gemelo (RT-002/DX-001): lo mínimo para pintarlo, teselado por regiones, reusando la caché
        // de layout (W-068). Y su export glTF 2.0 (DX-002).
        GetWarehouseScene::class => GetWarehouseSceneHandler::class,
        GetWarehouseSceneGltf::class => GetWarehouseSceneGltfHandler::class,
        // Módulo AI del gemelo 3D (roadmap 3D, código AI): slotting/anomalías/congestión/narración por REGLA
        // (determinista, sin ML). Lee el mismo camino de layout cacheado (W-068).
        GetAutoSlottingPlan::class => GetAutoSlottingPlanHandler::class,
        // Cierre del lazo del auto-slotting (AI-001): aplica un movimiento sugerido (reslot) moviendo stock
        // del bin origen al destino con motivo `reslotting`. Stateless, sobre el mismo inventario del put-away.
        ApplySlottingMove::class => ApplySlottingMoveHandler::class,
        // Ahorro MEDIDO del auto-slotting de un nodo (B2): metros al frente de picking de los reslots aplicados.
        // El lote de aprobación (ApproveSlottingMoves) NO va en este mapa: se invoca directo (la página y el
        // comando de consola resuelven su handler) para no anidar transacciones y leer sus contadores.
        GetSlottingSavings::class => GetSlottingSavingsHandler::class,
        GetWarehouseAnomalies::class => GetWarehouseAnomaliesHandler::class,
        SimulateAisleCongestion::class => SimulateAisleCongestionHandler::class,
        GetWarehouseNarration::class => GetWarehouseNarrationHandler::class,
        SuggestBinForPutAway::class => SuggestBinForPutAwayHandler::class,
        // Valorización fraccional y liquidación de bodega (OLA 5.2).
        RecordValuedReentry::class => RecordValuedReentryHandler::class,
        CreateWarehouseLiquidation::class => CreateWarehouseLiquidationHandler::class,
        ConfirmWarehouseLiquidation::class => ConfirmWarehouseLiquidationHandler::class,
        ListLocationsByNode::class => ListLocationsByNodeHandler::class,
        GetLocationsForSku::class => GetLocationsForSkuHandler::class,
        GetLocationInventory::class => GetLocationInventoryHandler::class,
        // Nodo de una ubicación para el alcance por ciudad/nodo del WMS de campo, detrás del QueryBus propio.
        GetLocationNode::class => GetLocationNodeHandler::class,
        GetPickPlanForSku::class => GetPickPlanForSkuHandler::class,
        ResolveBarcode::class => ResolveBarcodeHandler::class,
        ListCycleCounts::class => ListCycleCountsHandler::class,
        ListPhysicalOnHandByNode::class => ListPhysicalOnHandByNodeHandler::class,
        ListWarehouseLiquidations::class => ListWarehouseLiquidationsHandler::class,
        GetWarehouseLiquidation::class => GetWarehouseLiquidationHandler::class,
    ];

    public function register(): void
    {
        // Config del contexto (solo las claves que mapean env; el resto cae a defaults inline). Aporta el flag
        // opt-in del auto-apply de slotting (B2) y sus umbrales.
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-warehouse.php', 'logistics-warehouse');

        $this->app->bind(WarehouseLocationRepository::class, EloquentWarehouseLocationRepository::class);
        $this->app->bind(LocationStockRepository::class, EloquentLocationStockRepository::class);
        $this->app->bind(CycleCountRepository::class, EloquentCycleCountRepository::class);
        $this->app->bind(ProductBarcodeRepository::class, EloquentProductBarcodeRepository::class);

        // Reservas de picking identificables (W-002/W-088) y transferencias de stock (W-004/W-089): sus
        // repositorios de escritura. El lector de capacidad del bin (W-005/W-078) alimenta la invariante que
        // aplican put-away/ajuste/locate/transferencia vía BinCapacityChecker (autoresuelto por el contenedor).
        $this->app->bind(PickReservationRepository::class, EloquentPickReservationRepository::class);
        $this->app->bind(StockTransferRepository::class, EloquentStockTransferRepository::class);
        $this->app->bind(BinCapacityReader::class, EloquentBinCapacityReader::class);

        // Reconciliación del mapeo código→SKU (W-073): el SyncCatalogBarcodesDispatcher inyecta este
        // colaborador para RETIRAR los códigos que el catálogo ya no incluye. Tipo no nullable → el
        // contenedor lo resuelve (el dispatcher cae al no-op solo cuando se instancia a mano).
        $this->app->bind(BarcodeMappingReconciler::class, DbBarcodeMappingReconciler::class);

        // Lado de LECTURA del WMS, cacheado (W-068): el store en vivo SQL envuelto por el decorador que sirve
        // el layout 3D desde Valkey (forma primitiva, regla 7) con invalidación por evento. La misma instancia
        // singleton de WarehouseLayoutCache la usa el observador del outbox para invalidar, así el store lee la
        // generación y el observador la sube contra el MISMO store. Degradable: si Valkey cae, se lee en vivo.
        $this->app->singleton(WarehouseLayoutCache::class, function ($app): WarehouseLayoutCache {
            /** @var Config $config */
            $config = $app->make(Config::class);
            $store = $config->get('logistics-warehouse.layout_cache.store');

            /** @var CacheFactory $cacheFactory */
            $cacheFactory = $app->make(CacheFactory::class);
            $repository = $cacheFactory->store(is_string($store) && $store !== '' ? $store : null);
            assert($repository instanceof CacheRepository);

            return new WarehouseLayoutCache(
                $repository,
                (bool) $config->get('logistics-warehouse.layout_cache.enabled', true),
                (int) $config->get('logistics-warehouse.layout_cache.ttl_fresh', 30),
                (int) $config->get('logistics-warehouse.layout_cache.ttl_stale', 300),
            );
        });
        $this->app->bind(WarehouseQueryStore::class, function ($app): WarehouseQueryStore {
            return new CachedWarehouseQueryStore(
                $app->make(EloquentWarehouseQueryStore::class),
                $app->make(WarehouseLayoutCache::class),
            );
        });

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

        // Nodo de una ubicación para el alcance por ciudad/nodo del WMS de campo (lectura SQL de solo lectura):
        // el borde HTTP lo deriva por el QueryBus del propio contexto en vez de leer `warehouse_locations` suelto.
        $this->app->bind(LocationNodeReader::class, function ($app): LocationNodeReader {
            return new DbLocationNodeReader($app->make(ConnectionInterface::class));
        });

        // Cierre del lazo del auto-slotting (B2): el registro de aplicaciones da la IDEMPOTENCIA por `move_key`
        // (escritura) y la MEDICIÓN del ahorro por nodo (lectura). Una sola instancia cubre ambos puertos.
        $this->app->singleton(EloquentSlottingApplicationLedger::class);
        $this->app->bind(SlottingApplicationLedger::class, EloquentSlottingApplicationLedger::class);
        $this->app->bind(SlottingSavingsReader::class, EloquentSlottingApplicationLedger::class);

        // Auto-apply bajo umbral de confianza (B2): OPT-IN y por defecto APAGADO. Los umbrales llegan por
        // constructor desde la config (la capa de aplicación no lee `config()`): octane-safe y testeable.
        $this->app->bind(AutoSlottingAutoApplier::class, function ($app): AutoSlottingAutoApplier {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new AutoSlottingAutoApplier(
                $app->make(QueryBus::class),
                $app->make(ApproveSlottingMovesHandler::class),
                (bool) $config->get('logistics-warehouse.auto_slotting.autoapply.enabled', false),
                (float) $config->get('logistics-warehouse.auto_slotting.autoapply.min_confidence', 0.75),
                (float) $config->get('logistics-warehouse.auto_slotting.autoapply.min_gain_m', 5.0),
                (int) $config->get('logistics-warehouse.auto_slotting.autoapply.max_moves', 10),
            );
        });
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

        // Invalidación por evento de la caché del layout 3D (W-068): se engancha el invalidador como
        // OBSERVADOR del outbox desde el provider del propio contexto (como el conector SAP), sin editar la
        // config del outbox, para que el contexto siga autónomo. Idempotente: no se duplica en la lista.
        $this->registerLayoutCacheInvalidator();

        // Señal de tiempo real de la escena del gemelo (RT-001): el observador que publica
        // `warehouse.scene_updated` al canal del nodo cuando un hecho cambia sus bins/stock/picking. Se engancha
        // como OBSERVADOR del outbox desde el provider (mismo mecanismo que el invalidador y el conector SAP).
        $this->registerSceneRealtimeObserver();

        // Comandos de snapshot/backfill del saldo del WMS (W-030): el daily lo corre el scheduler (ver el
        // snippet de routes/console.php entregado al coordinador); el backfill se corre a mano una vez.
        if ($this->app->runningInConsole()) {
            $this->commands([
                BuildWarehouseStockSnapshotsCommand::class,
                BackfillWarehouseStockSnapshotsCommand::class,
                // Auto-apply del auto-slotting bajo umbral (B2): opt-in; el scheduler lo corre (snippet al
                // coordinador para routes/console.php). Con el flag apagado (default) no mueve nada.
                AutoApplySlottingCommand::class,
            ]);
        }

        // Sección de la pantalla «Configuration» (estilo Magento) que aporta Warehouse: el catálogo
        // configurable de factores de valorización. Se registra en el registro de settings sin que settings
        // conozca esta clave (cada contexto declara las suyas).
        $this->app->make(ConfigurationRegistry::class)->register(ValuationFactorsSection::class);
    }

    /**
     * Suma el invalidador de la caché del layout a los observadores del outbox (`logistics-outbox.observers`),
     * sin pisar los que ya estén. Un observador corre DESPUÉS de persistir el desenlace del mensaje, aislado
     * en try/catch por el relay: nunca cambia el despacho, los reintentos ni el dead-letter.
     */
    private function registerLayoutCacheInvalidator(): void
    {
        $this->pushOutboxObserver(WarehouseLayoutCacheInvalidator::class);
    }

    /**
     * Suma el observador de la señal de escena a los observadores del outbox (RT-001). Mismo criterio que el
     * invalidador: idempotente, sin pisar los que ya estén y sin editar la config del outbox.
     */
    private function registerSceneRealtimeObserver(): void
    {
        $this->pushOutboxObserver(WarehouseSceneRealtimeObserver::class);
    }

    /**
     * Agrega un observador a `logistics-outbox.observers` sin pisar los que ya estén (idempotente). Un
     * observador corre DESPUÉS de persistir el desenlace del mensaje, aislado en try/catch por el relay: nunca
     * cambia el despacho, los reintentos ni el dead-letter.
     *
     * @param class-string $observer
     */
    private function pushOutboxObserver(string $observer): void
    {
        /** @var Config $config */
        $config = $this->app->make(Config::class);

        $observers = array_values((array) $config->get('logistics-outbox.observers', []));
        if (!in_array($observer, $observers, true)) {
            $observers[] = $observer;
            $config->set('logistics-outbox.observers', $observers);
        }
    }
}
