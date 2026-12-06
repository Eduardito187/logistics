<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Providers;

use Illuminate\Http\Client\Factory as HttpClientFactory;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Logistics\Execution\Application\Command\AssembleDailyRoute\AssembleDailyRoute;
use Logistics\Execution\Application\Command\AssembleDailyRoute\AssembleDailyRouteHandler;
use Logistics\Execution\Application\Command\AssemblePickTask\AssemblePickTask;
use Logistics\Execution\Application\Command\AssemblePickTask\AssemblePickTaskHandler;
use Logistics\Execution\Application\Command\AssignShelfLocation\AssignShelfLocation;
use Logistics\Execution\Application\Command\AssignShelfLocation\AssignShelfLocationHandler;
use Logistics\Execution\Application\Command\AttachDeliveryPhotos\AttachDeliveryPhotos;
use Logistics\Execution\Application\Command\AttachDeliveryPhotos\AttachDeliveryPhotosHandler;
use Logistics\Execution\Application\Command\AttachShipmentToRoute\AttachShipmentToRoute;
use Logistics\Execution\Application\Command\AttachShipmentToRoute\AttachShipmentToRouteHandler;
use Logistics\Execution\Application\Command\BuildCollectionRoute\BuildCollectionRoute;
use Logistics\Execution\Application\Command\BuildCollectionRoute\BuildCollectionRouteHandler;
use Logistics\Execution\Application\Command\CaptureDeliveryEvidence\CaptureDeliveryEvidence;
use Logistics\Execution\Application\Command\CaptureDeliveryEvidence\CaptureDeliveryEvidenceHandler;
use Logistics\Execution\Application\Command\CloseDriverRoute\CloseDriverRoute;
use Logistics\Execution\Application\Command\CloseDriverRoute\CloseDriverRouteHandler;
use Logistics\Execution\Application\Command\CloseTransferWithShortage\CloseTransferWithShortage;
use Logistics\Execution\Application\Command\CloseTransferWithShortage\CloseTransferWithShortageHandler;
use Logistics\Execution\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Execution\Application\Command\ConfirmPick\ConfirmPickHandler;
use Logistics\Execution\Application\Command\CreateFailureReason\CreateFailureReason;
use Logistics\Execution\Application\Command\CreateFailureReason\CreateFailureReasonHandler;
use Logistics\Execution\Application\Command\DeactivateFailureReason\DeactivateFailureReason;
use Logistics\Execution\Application\Command\DeactivateFailureReason\DeactivateFailureReasonHandler;
use Logistics\Execution\Application\Command\DetachShipmentFromRoute\DetachShipmentFromRoute;
use Logistics\Execution\Application\Command\DetachShipmentFromRoute\DetachShipmentFromRouteHandler;
use Logistics\Execution\Application\Command\MarkShipmentDeparted\MarkShipmentDeparted;
use Logistics\Execution\Application\Command\MarkShipmentDeparted\MarkShipmentDepartedHandler;
use Logistics\Execution\Application\Command\MarkStopArrived\MarkStopArrived;
use Logistics\Execution\Application\Command\MarkStopArrived\MarkStopArrivedHandler;
use Logistics\Execution\Application\Command\OpenDelivery\OpenDelivery;
use Logistics\Execution\Application\Command\OpenDelivery\OpenDeliveryHandler;
use Logistics\Execution\Application\Command\OpenNodeReception\OpenNodeReception;
use Logistics\Execution\Application\Command\OpenNodeReception\OpenNodeReceptionHandler;
use Logistics\Execution\Application\Command\ReceiveUnitAtNode\ReceiveUnitAtNode;
use Logistics\Execution\Application\Command\ReceiveUnitAtNode\ReceiveUnitAtNodeHandler;
use Logistics\Execution\Application\Command\ReconcileNodeReception\ReconcileNodeReception;
use Logistics\Execution\Application\Command\ReconcileNodeReception\ReconcileNodeReceptionHandler;
use Logistics\Execution\Application\Command\RecordCarrierHandoff\RecordCarrierHandoff;
use Logistics\Execution\Application\Command\RecordCarrierHandoff\RecordCarrierHandoffHandler;
use Logistics\Execution\Application\Command\RecordEvidenceValidation\RecordEvidenceValidation;
use Logistics\Execution\Application\Command\RecordEvidenceValidation\RecordEvidenceValidationHandler;
use Logistics\Execution\Application\Command\RecordFailedDelivery\RecordFailedDelivery;
use Logistics\Execution\Application\Command\RecordFailedDelivery\RecordFailedDeliveryHandler;
use Logistics\Execution\Application\Command\RecordLoadScan\RecordLoadScan;
use Logistics\Execution\Application\Command\RecordLoadScan\RecordLoadScanHandler;
use Logistics\Execution\Application\Command\RecordNodeReception\RecordNodeReception;
use Logistics\Execution\Application\Command\RecordNodeReception\RecordNodeReceptionHandler;
use Logistics\Execution\Application\Command\RecordPreparationScan\RecordPreparationScan;
use Logistics\Execution\Application\Command\RecordPreparationScan\RecordPreparationScanHandler;
use Logistics\Execution\Application\Command\RecordProofOfDelivery\RecordProofOfDelivery;
use Logistics\Execution\Application\Command\RecordProofOfDelivery\RecordProofOfDeliveryHandler;
use Logistics\Execution\Application\Command\RecordStoreDrop\RecordStoreDrop;
use Logistics\Execution\Application\Command\RecordStoreDrop\RecordStoreDropHandler;
use Logistics\Execution\Application\Command\RecordUnloadScan\RecordUnloadScan;
use Logistics\Execution\Application\Command\RecordUnloadScan\RecordUnloadScanHandler;
use Logistics\Execution\Application\Command\ReorderRouteStops\ReorderRouteStops;
use Logistics\Execution\Application\Command\ReorderRouteStops\ReorderRouteStopsHandler;
use Logistics\Execution\Application\Command\ReportDeliveryIssue\ReportDeliveryIssue;
use Logistics\Execution\Application\Command\ReportDeliveryIssue\ReportDeliveryIssueHandler;
use Logistics\Execution\Application\Command\ReportVehicleIncident\ReportVehicleIncident;
use Logistics\Execution\Application\Command\ReportVehicleIncident\ReportVehicleIncidentHandler;
use Logistics\Execution\Application\Command\ResolveDeliveryFailure\ResolveDeliveryFailure;
use Logistics\Execution\Application\Command\ResolveDeliveryFailure\ResolveDeliveryFailureHandler;
use Logistics\Execution\Application\Command\SkipRouteStop\SkipRouteStop;
use Logistics\Execution\Application\Command\SkipRouteStop\SkipRouteStopHandler;
use Logistics\Execution\Application\Command\StartDriverRoute\StartDriverRoute;
use Logistics\Execution\Application\Command\StartDriverRoute\StartDriverRouteHandler;
use Logistics\Execution\Application\Command\UnskipRouteStop\UnskipRouteStop;
use Logistics\Execution\Application\Command\UnskipRouteStop\UnskipRouteStopHandler;
use Logistics\Execution\Application\Command\UpdateFailureReason\UpdateFailureReason;
use Logistics\Execution\Application\Command\UpdateFailureReason\UpdateFailureReasonHandler;
use Logistics\Execution\Application\Contract\DeliveryEvidenceReader;
use Logistics\Execution\Application\Contract\DeliveryReferenceReader;
use Logistics\Execution\Application\Contract\EvidenceStorage;
use Logistics\Execution\Application\Contract\FailureReasonCatalog;
use Logistics\Execution\Application\Contract\LiveRouteStateReader;
use Logistics\Execution\Application\Contract\LocationInventoryWriter;
use Logistics\Execution\Application\Contract\NodeReceptionListReader;
use Logistics\Execution\Application\Contract\NodeReceptionTargetReader;
use Logistics\Execution\Application\Contract\OrderLabelsGate;
use Logistics\Execution\Application\Contract\PlannedRouteStopsProvider;
use Logistics\Execution\Application\Contract\ProductBarcodeResolver;
use Logistics\Execution\Application\Contract\RouteGeometryReader;
use Logistics\Execution\Application\Contract\RouteOriginLocator;
use Logistics\Execution\Application\Contract\RouteStopsReconciler;
use Logistics\Execution\Application\Contract\ScanBatchLedger;
use Logistics\Execution\Application\Contract\ShipmentFulfillmentReader;
use Logistics\Execution\Application\Contract\ShipmentItineraryReader;
use Logistics\Execution\Application\Contract\ShipmentRouteFactsReader;
use Logistics\Execution\Application\Contract\ShipmentUnitIdsReader;
use Logistics\Execution\Application\Contract\ShipmentUnitProductReader;
use Logistics\Execution\Application\Contract\StopEnrichmentReader;
use Logistics\Execution\Application\Contract\TransferDestinationReader;
use Logistics\Execution\Application\Contract\VehicleFitnessReader;
use Logistics\Execution\Application\Contract\WarehouseLocationReader;
use Logistics\Execution\Application\Query\GetDeliveryEvidence\GetDeliveryEvidence;
use Logistics\Execution\Application\Query\GetDeliveryEvidence\GetDeliveryEvidenceHandler;
use Logistics\Execution\Application\Query\GetDeliveryState\GetDeliveryState;
use Logistics\Execution\Application\Query\GetDeliveryState\GetDeliveryStateHandler;
use Logistics\Execution\Application\Query\GetDriverRoute\GetDriverRoute;
use Logistics\Execution\Application\Query\GetDriverRoute\GetDriverRouteHandler;
use Logistics\Execution\Application\Query\GetDriverRouteLifecycle\GetDriverRouteLifecycle;
use Logistics\Execution\Application\Query\GetDriverRouteLifecycle\GetDriverRouteLifecycleHandler;
use Logistics\Execution\Application\Query\GetNodeReception\GetNodeReception;
use Logistics\Execution\Application\Query\GetNodeReception\GetNodeReceptionHandler;
use Logistics\Execution\Application\Query\GetPickWorklist\GetPickWorklist;
use Logistics\Execution\Application\Query\GetPickWorklist\GetPickWorklistHandler;
use Logistics\Execution\Application\Query\GetRouteStop\GetRouteStop;
use Logistics\Execution\Application\Query\GetRouteStop\GetRouteStopHandler;
use Logistics\Execution\Application\Query\ListActiveFailureReasons\ListActiveFailureReasons;
use Logistics\Execution\Application\Query\ListActiveFailureReasons\ListActiveFailureReasonsHandler;
use Logistics\Execution\Application\Query\ListDeliveriesByVehicle\ListDeliveriesByVehicle;
use Logistics\Execution\Application\Query\ListDeliveriesByVehicle\ListDeliveriesByVehicleHandler;
use Logistics\Execution\Application\Query\ListFailureReasons\ListFailureReasons;
use Logistics\Execution\Application\Query\ListFailureReasons\ListFailureReasonsHandler;
use Logistics\Execution\Application\Query\ListNodeReceptions\ListNodeReceptions;
use Logistics\Execution\Application\Query\ListNodeReceptions\ListNodeReceptionsHandler;
use Logistics\Execution\Application\Query\ResolveNodeReceptionTarget\ResolveNodeReceptionTarget;
use Logistics\Execution\Application\Query\ResolveNodeReceptionTarget\ResolveNodeReceptionTargetHandler;
use Logistics\Execution\Application\Query\VerifyLabel\VerifyLabel;
use Logistics\Execution\Application\Query\VerifyLabel\VerifyLabelHandler;
use Logistics\Execution\Application\Service\StaleRouteStops;
use Logistics\Execution\Domain\Contract\DeliveryEvidenceRepository;
use Logistics\Execution\Domain\Contract\DeliveryIssueRepository;
use Logistics\Execution\Domain\Contract\DeliveryRepository;
use Logistics\Execution\Domain\Contract\FailureReasonRepository;
use Logistics\Execution\Domain\Contract\LabelVerificationGateway;
use Logistics\Execution\Domain\Contract\NodeReceptionRepository;
use Logistics\Execution\Domain\Contract\PickTaskRepository;
use Logistics\Execution\Domain\Contract\SignaturePolicy;
use Logistics\Execution\Domain\Contract\VehicleIncidentRepository;
use Logistics\Execution\Domain\Contract\VehicleRouteRepository;
use Logistics\Execution\Infrastructure\Console\AdvanceStuckDeliveriesCommand;
use Logistics\Execution\Infrastructure\Console\OpenMissingDeliveriesCommand;
use Logistics\Execution\Infrastructure\Console\PruneScanEventsCommand;
use Logistics\Execution\Infrastructure\Console\SeedFailureReasonsCommand;
use Logistics\Execution\Infrastructure\Labels\SodiumLabelVerificationGateway;
use Logistics\Execution\Infrastructure\Labels\StubLabelVerificationGateway;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DbRouteStopsReconciler;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentDeliveryEvidenceRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentDeliveryIssueRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentDeliveryRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentFailureReasonRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentNodeReceptionRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentPickTaskRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentVehicleIncidentRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentVehicleRouteRepository;
use Logistics\Execution\Infrastructure\ReadModel\ClosureProductBarcodeResolver;
use Logistics\Execution\Infrastructure\ReadModel\CommandBusLocationInventoryWriter;
use Logistics\Execution\Infrastructure\ReadModel\DbDeliveryReferenceReader;
use Logistics\Execution\Infrastructure\ReadModel\DbFailureReasonCatalog;
use Logistics\Execution\Infrastructure\ReadModel\DbNodeReceptionListReader;
use Logistics\Execution\Infrastructure\ReadModel\DbNodeReceptionTargetReader;
use Logistics\Execution\Infrastructure\ReadModel\DbOrderLabelsGate;
use Logistics\Execution\Infrastructure\ReadModel\DbPlannedRouteStopsProvider;
use Logistics\Execution\Infrastructure\ReadModel\DbRouteGeometryReader;
use Logistics\Execution\Infrastructure\ReadModel\DbRouteOriginLocator;
use Logistics\Execution\Infrastructure\ReadModel\DbScanBatchLedger;
use Logistics\Execution\Infrastructure\ReadModel\DbShipmentFulfillmentReader;
use Logistics\Execution\Infrastructure\ReadModel\DbShipmentItineraryReader;
use Logistics\Execution\Infrastructure\ReadModel\DbShipmentRouteFactsReader;
use Logistics\Execution\Infrastructure\ReadModel\DbShipmentUnitIdsReader;
use Logistics\Execution\Infrastructure\ReadModel\DbShipmentUnitProductReader;
use Logistics\Execution\Infrastructure\ReadModel\DbStopEnrichmentReader;
use Logistics\Execution\Infrastructure\ReadModel\DbVehicleFitnessReader;
use Logistics\Execution\Infrastructure\ReadModel\EloquentDeliveryEvidenceReader;
use Logistics\Execution\Infrastructure\ReadModel\QueryBusLiveRouteStateReader;
use Logistics\Execution\Infrastructure\ReadModel\QueryBusTransferDestinationReader;
use Logistics\Execution\Infrastructure\ReadModel\QueryBusWarehouseLocationReader;
use Logistics\Execution\Infrastructure\Routing\OsrmStreetGeometry;
use Logistics\Execution\Infrastructure\Settings\SettingsSignaturePolicy;
use Logistics\Execution\Infrastructure\Storage\FilesystemEvidenceStorage;
use Logistics\Execution\Presentation\Console\ReconcileRouteStopsCommand;
use Logistics\Execution\Presentation\Filament\Configuration\PodSignatureSection;
use Logistics\Execution\Presentation\Http\ServeEvidenceFileController;
use Logistics\Execution\Presentation\Support\EvidenceFileUrl;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationRegistry;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Registro del bounded context Ejecución.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class ExecutionServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler del contexto (comandos y consultas).
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        OpenDelivery::class => OpenDeliveryHandler::class,
        DetachShipmentFromRoute::class => DetachShipmentFromRouteHandler::class,
        RecordPreparationScan::class => RecordPreparationScanHandler::class,
        RecordLoadScan::class => RecordLoadScanHandler::class,
        MarkShipmentDeparted::class => MarkShipmentDepartedHandler::class,
        RecordUnloadScan::class => RecordUnloadScanHandler::class,
        RecordProofOfDelivery::class => RecordProofOfDeliveryHandler::class,
        RecordStoreDrop::class => RecordStoreDropHandler::class,
        RecordCarrierHandoff::class => RecordCarrierHandoffHandler::class,
        CloseTransferWithShortage::class => CloseTransferWithShortageHandler::class,
        AttachDeliveryPhotos::class => AttachDeliveryPhotosHandler::class,
        RecordFailedDelivery::class => RecordFailedDeliveryHandler::class,
        RecordNodeReception::class => RecordNodeReceptionHandler::class,
        OpenNodeReception::class => OpenNodeReceptionHandler::class,
        ReceiveUnitAtNode::class => ReceiveUnitAtNodeHandler::class,
        ReconcileNodeReception::class => ReconcileNodeReceptionHandler::class,
        AssembleDailyRoute::class => AssembleDailyRouteHandler::class,
        BuildCollectionRoute::class => BuildCollectionRouteHandler::class,
        AttachShipmentToRoute::class => AttachShipmentToRouteHandler::class,
        ReportVehicleIncident::class => ReportVehicleIncidentHandler::class,
        ReportDeliveryIssue::class => ReportDeliveryIssueHandler::class,
        CaptureDeliveryEvidence::class => CaptureDeliveryEvidenceHandler::class,
        RecordEvidenceValidation::class => RecordEvidenceValidationHandler::class,
        GetDeliveryEvidence::class => GetDeliveryEvidenceHandler::class,
        GetDeliveryState::class => GetDeliveryStateHandler::class,
        GetNodeReception::class => GetNodeReceptionHandler::class,
        GetDriverRoute::class => GetDriverRouteHandler::class,
        ListDeliveriesByVehicle::class => ListDeliveriesByVehicleHandler::class,
        VerifyLabel::class => VerifyLabelHandler::class,
        // Catálogo configurable de motivos de entrega fallida (CQRS).
        CreateFailureReason::class => CreateFailureReasonHandler::class,
        UpdateFailureReason::class => UpdateFailureReasonHandler::class,
        DeactivateFailureReason::class => DeactivateFailureReasonHandler::class,
        ListFailureReasons::class => ListFailureReasonsHandler::class,
        ListActiveFailureReasons::class => ListActiveFailureReasonsHandler::class,
        ResolveDeliveryFailure::class => ResolveDeliveryFailureHandler::class,
        // Picking (OLA 3.2/4.3/4.4): armar la worklist, confirmar por escaneo y consultar el saldo.
        AssemblePickTask::class => AssemblePickTaskHandler::class,
        ConfirmPick::class => ConfirmPickHandler::class,
        GetPickWorklist::class => GetPickWorklistHandler::class,
    ];

    // ── Bloque field-flow: ciclo de la ruta del día, llegada a parada (KPIs) ──────────────────────────
    /**
     * @var array<class-string, class-string>
     */
    private const array FIELD_FLOW_HANDLERS = [
        StartDriverRoute::class => StartDriverRouteHandler::class,
        CloseDriverRoute::class => CloseDriverRouteHandler::class,
        MarkStopArrived::class => MarkStopArrivedHandler::class,
        SkipRouteStop::class => SkipRouteStopHandler::class,
        UnskipRouteStop::class => UnskipRouteStopHandler::class,
        ReorderRouteStops::class => ReorderRouteStopsHandler::class,
        GetDriverRouteLifecycle::class => GetDriverRouteLifecycleHandler::class,
        GetRouteStop::class => GetRouteStopHandler::class,
    ];
    // ── fin bloque field-flow ──

    // ── Bloque node-receptions: apertura derivada, listado, estante, conciliación con motivos ─────────
    /**
     * @var array<class-string, class-string>
     */
    private const array NODE_RECEPTION_HANDLERS = [
        ResolveNodeReceptionTarget::class => ResolveNodeReceptionTargetHandler::class,
        ListNodeReceptions::class => ListNodeReceptionsHandler::class,
        AssignShelfLocation::class => AssignShelfLocationHandler::class,
    ];
    // ── fin bloque node-receptions ──

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-execution.php', 'logistics-execution');

        $this->app->bind(DeliveryRepository::class, EloquentDeliveryRepository::class);
        $this->app->bind(NodeReceptionRepository::class, EloquentNodeReceptionRepository::class);
        // Catálogo configurable de motivos de entrega fallida: repositorio del agregado (admin) y lector del
        // catálogo activo (validación del flujo de entrega fallida, memoizado por request).
        $this->app->bind(FailureReasonRepository::class, EloquentFailureReasonRepository::class);
        $this->app->bind(FailureReasonCatalog::class, static function ($app): FailureReasonCatalog {
            return new DbFailureReasonCatalog($app->make('db')->connection());
        });
        $this->app->bind(VehicleRouteRepository::class, EloquentVehicleRouteRepository::class);
        $this->app->bind(VehicleIncidentRepository::class, EloquentVehicleIncidentRepository::class);
        // Picking (OLA 3.2): repositorio del agregado PickTask (lista de recojo con sus renglones).
        $this->app->bind(PickTaskRepository::class, EloquentPickTaskRepository::class);
        $this->app->bind(DeliveryIssueRepository::class, EloquentDeliveryIssueRepository::class);
        // Evidencia anti-fraude ligada al cliente: repositorio (escritura) y reader (lectura CQRS).
        $this->app->bind(DeliveryEvidenceRepository::class, EloquentDeliveryEvidenceRepository::class);
        $this->app->bind(DeliveryEvidenceReader::class, EloquentDeliveryEvidenceReader::class);

        // Enriquecedores cross-context de la ruta del chofer (lectura directa, sin acoplar el dominio):
        // teléfono/referencia/líneas desde shipments y la geometría de la ruta desde el plan (planning).
        $this->app->bind(StopEnrichmentReader::class, static function ($app): StopEnrichmentReader {
            return new DbStopEnrichmentReader($app->make('db')->connection());
        });
        // Paradas del plan publicado para armar la ruta del día (el backend ensambla; la app no manda paradas).
        $this->app->bind(PlannedRouteStopsProvider::class, static function ($app): PlannedRouteStopsProvider {
            return new DbPlannedRouteStopsProvider($app->make('db')->connection());
        });
        // Hechos del envío para la regla de la ruta del día: día de cierre (no mostrar un envío ya entregado en
        // una fecha anterior) y coordenadas del destino. SIN este binding, StaleRouteStops y el filtro de
        // ensamblado quedaban en null (parámetros opcionales) y la ruta arrastraba paradas de otros días.
        $this->app->bind(ShipmentRouteFactsReader::class, static function ($app): ShipmentRouteFactsReader {
            return new DbShipmentRouteFactsReader($app->make('db')->connection());
        });
        // Saneo de las paradas de más en rutas no cerradas (comando logistics:execution:reconcile-route-stops).
        $this->app->bind(RouteStopsReconciler::class, static function ($app): RouteStopsReconciler {
            return new DbRouteStopsReconciler(
                $app->make('db')->connection(),
                $app->make(VehicleRouteRepository::class),
                $app->make(PlannedRouteStopsProvider::class),
                $app->make(StaleRouteStops::class),
            );
        });
        // Referencia legible del envío (pedido/cliente/dirección) para las entregas del chofer: NUNCA UUID.
        $this->app->bind(DeliveryReferenceReader::class, static function ($app): DeliveryReferenceReader {
            return new DbDeliveryReferenceReader($app->make('db')->connection());
        });

        // ── Bloque field-flow ──────────────────────────────────────────────────────────────────────────
        // Bultos de cada envío (units_total / unit_ids) para paradas y entregas; libro de idempotencia por
        // ítem del lote de escaneos; aptitud del vehículo (checklist pre-viaje de Flota).
        $this->app->bind(ShipmentUnitIdsReader::class, static function ($app): ShipmentUnitIdsReader {
            return new DbShipmentUnitIdsReader($app->make('db')->connection());
        });
        $this->app->bind(ScanBatchLedger::class, static function ($app): ScanBatchLedger {
            return new DbScanBatchLedger($app->make('db')->connection());
        });
        $this->app->bind(VehicleFitnessReader::class, static function ($app): VehicleFitnessReader {
            return new DbVehicleFitnessReader($app->make('db')->connection());
        });
        // ── fin bloque field-flow ──
        // Punto de salida de la ruta = sede/almacén base del vehículo (su carrier_hub si es de transportadora),
        // leído de fleet_vehicles → network_nodes. Anteponerlo a las paradas hace que la polilínea del chofer
        // arranque en SU almacén, no en el origen del envío.
        $this->app->bind(RouteOriginLocator::class, static function ($app): RouteOriginLocator {
            return new DbRouteOriginLocator($app->make('db')->connection());
        });
        $this->app->bind(RouteGeometryReader::class, static function ($app): RouteGeometryReader {
            // Si el plan existe sin geometría, se le pide a Planificación (su servicio de aplicación) que la
            // calcule y persista; Ejecución no escribe sobre Planning por sí misma.
            $refresher = 'Logistics\\Planning\\Application\\Service\\PlanGeometryRefresher';
            $ensure = class_exists($refresher)
                ? static function (string $vehicleId, string $date) use ($app, $refresher): bool {
                    $service = $app->make($refresher);

                    return is_object($service) && method_exists($service, 'ensureForVehicleAndDate')
                        && $service->ensureForVehicleAndDate($vehicleId, $date) === true;
                }
            : null;

            // Sin plan con geometría, se rutea por CALLES las paradas de la ruta (OSRM), para que la ruta del
            // chofer nunca salga en línea recta por el solo hecho de no tener plan. Host por config compartido
            // (default OSRM público, sin depender del `.env`); con el host vacío el servicio devuelve null y
            // el lector recién ahí cae a la recta.
            $osrm = new OsrmStreetGeometry(
                $app->make(HttpClientFactory::class),
                (string) config('planning.osrm_host', ''),
                (int) config('planning.osrm_timeout', 5),
            );
            $streetForStops = static function (array $points) use ($osrm): ?array {
                /** @var list<array{0: float, 1: float}> $points */
                return $osrm->forPoints($points);
            };

            // Punto de salida del vehículo (sede/almacén base) para anteponer a las paradas en el respaldo
            // (ruteo por calles y recta), unificando la asimetría con la vía del plan.
            $origin = $app->make(RouteOriginLocator::class);
            $originForVehicle = static function (string $vehicleId) use ($origin): ?array {
                return $origin->originFor($vehicleId);
            };

            return new DbRouteGeometryReader(
                $app->make('db')->connection(),
                $ensure,
                $streetForStops,
                $originForVehicle,
            );
        });

        // Estado en vivo de la ruta (ETA viva + "fuera de ruta") desde el motor único de ETA de telemetría,
        // por el QueryBus compartido. Si el contexto telemetría no está cargado, el lector degrada a null.
        $this->app->bind(LiveRouteStateReader::class, static function ($app): LiveRouteStateReader {
            return new QueryBusLiveRouteStateReader($app->make(QueryBus::class));
        });

        // Lectura del fulfillment_mode del envío (desde shipments, read-only) para bifurcar la ejecución
        // dropship vs. OWNED/FBD sin acoplar el dominio al contexto shipments.
        $this->app->bind(ShipmentFulfillmentReader::class, static function ($app): ShipmentFulfillmentReader {
            return new DbShipmentFulfillmentReader($app->make('db')->connection());
        });

        // Puerta de etiquetas (lectura cruzada tolerante) para avisar/bloquear despacho sin etiqueta.
        $this->app->bind(OrderLabelsGate::class, static function ($app): OrderLabelsGate {
            return new DbOrderLabelsGate($app->make('db')->connection());
        });

        // Política de firma en el POD (switch global on/off desde settings, default off).
        $this->app->bind(SignaturePolicy::class, static function ($app): SignaturePolicy {
            return new SettingsSignaturePolicy($app->make(QueryBus::class));
        });

        // Handler de SALIDA: explícito para inyectar el flag de bloqueo (default apagado: no traba la salida).
        $this->app->bind(MarkShipmentDepartedHandler::class, static function ($app): MarkShipmentDepartedHandler {
            return new MarkShipmentDepartedHandler(
                $app->make(DeliveryRepository::class),
                $app->make(RecordDomainEvents::class),
                $app->make(OrderLabelsGate::class),
                (bool) config('logistics-labels.dispatch.block_without_labels', false),
            );
        });

        // ¿El envío es un traspaso interno y a qué nodo va? Lo responde envíos por su consulta pública; la
        // entrega en tienda de un traspaso en su nodo destino cierra la entrega (no hay cliente que firme).
        $this->app->bind(TransferDestinationReader::class, static function ($app): TransferDestinationReader {
            return new QueryBusTransferDestinationReader($app->make(QueryBus::class));
        });

        // Itinerario multi-tramo del envío (tabla shipment_legs, read-only): distingue un HUB INTERMEDIO del
        // DESTINO FINAL para que dejar la carga en un nodo de paso cierre el tramo (no la entrega).
        $this->app->bind(ShipmentItineraryReader::class, static function ($app): ShipmentItineraryReader {
            return new DbShipmentItineraryReader($app->make('db')->connection());
        });

        // La entrega en tienda / handoff arman el handler EXPLÍCITAMENTE para inyectar sus lectores: una
        // dependencia nullable del contenedor (?Tipo $x = null) llega NULL aunque sea resoluble, así que acá
        // se pasan a mano (gotcha container-nullable-dependency). Sin esto, la guarda multi-tramo (itinerario)
        // y el cierre de traspaso (destino/bultos) quedarían inertes.
        $this->app->bind(RecordStoreDropHandler::class, static function ($app): RecordStoreDropHandler {
            return new RecordStoreDropHandler(
                $app->make(DeliveryRepository::class),
                $app->make(VehicleRouteRepository::class),
                $app->make(ShipmentFulfillmentReader::class),
                $app->make(RecordDomainEvents::class),
                $app->make(ShipmentUnitIdsReader::class),
                $app->make(TransferDestinationReader::class),
                $app->make(ShipmentItineraryReader::class),
            );
        });
        $this->app->bind(RecordCarrierHandoffHandler::class, static function ($app): RecordCarrierHandoffHandler {
            return new RecordCarrierHandoffHandler(
                $app->make(DeliveryRepository::class),
                $app->make(RecordDomainEvents::class),
                $app->make(ShipmentItineraryReader::class),
            );
        });

        // Producto de cada bulto (foto, nombre, SKU, N de M) para la recepción en nodo: lectura en lote de
        // shipment_units → shipment_lines, read-only.
        $this->app->bind(ShipmentUnitProductReader::class, static function ($app): ShipmentUnitProductReader {
            return new DbShipmentUnitProductReader($app->make('db')->connection());
        });

        // El handler de incidentes necesita los minutos de retraso (incidente MENOR) de la config, que
        // no se autoinyectan como primitivo: se arma acá leyéndolos del contexto.
        $this->app->bind(ReportVehicleIncidentHandler::class, function ($app): ReportVehicleIncidentHandler {
            $minutes = (int) $app->make('config')->get('logistics-execution.incident.minor_delay_minutes', 120);

            return new ReportVehicleIncidentHandler(
                $app->make(VehicleRouteRepository::class),
                $app->make(VehicleIncidentRepository::class),
                $app->make(RecordDomainEvents::class),
                $minutes,
            );
        });

        // Subida de evidencias (prueba de entrega y daños) a los discos S3-compatible de la plataforma,
        // con reintento. Detrás de la puerta de Application EvidenceStorage para no acoplar la
        // Presentation al almacenamiento.
        $this->app->bind(EvidenceStorage::class, function ($app): EvidenceStorage {
            $config = $app->make('config');

            /** @var array<string, string> $disks */
            $disks = (array) $config->get('logistics-execution.evidence_disks', ['pod' => 'pod', 'damage' => 'damage']);
            $attempts = (int) $config->get('logistics-execution.evidence_upload_attempts', 3);

            return new FilesystemEvidenceStorage(array_map('strval', $disks), $attempts);
        });

        // Verificación de etiqueta firmada offline (P1-EXE-12). Si hay claves públicas Ed25519 cargadas
        // en config, se usa el verificador REAL (SodiumLabelVerificationGateway); si no, cae al stub
        // (valida forma + id de clave conocido) para poder operar sin claves. El dominio y la aplicación
        // no cambian: ambos están detrás del mismo contrato.
        $this->app->bind(LabelVerificationGateway::class, function ($app): LabelVerificationGateway {
            $config = $app->make('config');

            /** @var array<int, string> $publicKeys */
            $publicKeys = (array) $config->get('logistics-execution.label_public_keys', []);
            $decoded = self::decodePublicKeys($publicKeys);

            if ($decoded !== []) {
                return new SodiumLabelVerificationGateway($decoded);
            }

            /** @var list<int> $knownKeyIds */
            $knownKeyIds = (array) $config->get('logistics-execution.label_known_key_ids', [1]);

            return new StubLabelVerificationGateway(array_values(array_map('intval', $knownKeyIds)));
        });

        // ── Bloque picking (OLA 3.2/4.3/4.4) ──────────────────────────────────────────────────────────
        // Lecturas/escrituras cruzadas al WMS (contexto warehouse) por los buses CQRS compartidos, SIN
        // dependencia composer entre contextos:
        //  - de qué ubicación recoger un SKU (GetLocationsForSku) para armar la worklist;
        //  - descuento de inventario de la ubicación al confirmar el pick (AdjustLocationInventory, motivo 'pick').
        $this->app->bind(WarehouseLocationReader::class, static function ($app): WarehouseLocationReader {
            return new QueryBusWarehouseLocationReader($app->make(QueryBus::class));
        });
        $this->app->bind(LocationInventoryWriter::class, static function ($app): LocationInventoryWriter {
            return new CommandBusLocationInventoryWriter($app->make(CommandBus::class));
        });
        // Código de barras de producto → SKU (OLA 3.3): se consume la consulta `ResolveBarcode` de warehouse
        // por el QueryBus SOLO si ese contexto ya la publicó (class_exists). Mientras no exista, el resolutor
        // queda inerte (devuelve null) y el picking valida por etiqueta de bulto; cuando warehouse publique 3.3
        // la validación por código de barras funciona sin tocar la ejecución.
        $this->app->bind(ProductBarcodeResolver::class, function ($app): ProductBarcodeResolver {
            $queryClass = 'Logistics\\Warehouse\\Application\\Query\\ResolveBarcode\\ResolveBarcode';
            if (!class_exists($queryClass)) {
                return new ClosureProductBarcodeResolver;
            }

            $resolver = static function (string $barcode) use ($app, $queryClass): ?string {
                $query = new $queryClass($barcode);

                $bus = $app->make(QueryBus::class);
                $result = $bus instanceof QueryBus ? $bus->ask($query) : null;

                // `ResolveBarcode` de warehouse devuelve el SKU como string (o null si el código no está
                // mapeado). Se tolera además, sin acoplarse al tipo concreto, una eventual vista/objeto que
                // exponga el SKU en una propiedad `sku`, por compatibilidad hacia adelante.
                $sku = match (true) {
                    is_string($result) => $result,
                    is_object($result) => (get_object_vars($result)['sku'] ?? null),
                    default => null,
                };

                return is_string($sku) && trim($sku) !== '' ? $sku : null;
            };

            return new ClosureProductBarcodeResolver($resolver);
        });
        // ── fin bloque picking ──

        // Bloque node-receptions (ver registerNodeReceptionReaders()).
        $this->registerNodeReceptionReaders();
    }

    // ── Bloque node-receptions ─────────────────────────────────────────────────────────────────────
    /**
     * Lecturas cross-context de la recepción en nodo (read-only, query builder): derivar destino/origen/
     * manifiesto al abrir con solo el envío, y el listado paginado por nodo y estado sin N+1.
     */
    private function registerNodeReceptionReaders(): void
    {
        $this->app->bind(NodeReceptionTargetReader::class, static function ($app): NodeReceptionTargetReader {
            return new DbNodeReceptionTargetReader($app->make('db')->connection());
        });
        $this->app->bind(NodeReceptionListReader::class, static function ($app): NodeReceptionListReader {
            return new DbNodeReceptionListReader($app->make('db')->connection());
        });
    }
    // ── fin bloque node-receptions ──

    /**
     * Decodifica las claves públicas de etiquetas de base64 a bytes crudos. Descarta las que no decodifican
     * para no voltear el arranque por una clave mal cargada: el gateway igual valida su longitud.
     *
     * @param  array<int|string, mixed> $publicKeys id de clave => clave pública en base64
     * @return array<int, string>
     */
    private static function decodePublicKeys(array $publicKeys): array
    {
        $decoded = [];
        foreach ($publicKeys as $id => $base64) {
            if (!is_string($base64) || trim($base64) === '') {
                continue;
            }

            $raw = base64_decode(trim($base64), true);
            if ($raw !== false && $raw !== '') {
                $decoded[(int) $id] = $raw;
            }
        }

        return $decoded;
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        // Vistas Blade del contexto (p. ej. el mapa de la ruta en el admin), bajo el namespace
        // `logistics-execution::`.
        $this->loadViewsFrom(__DIR__.'/../../../resources/views', 'logistics-execution');

        // Archivos de evidencia de entrega (firma, fotos, documento) en disco privado local: ruta FIRMADA y
        // con vencimiento (la firma es la credencial; sin sesión ni token). La emite EvidenceFileUrl.
        Route::get('api/v1/evidence-files/{disk}/{path}', ServeEvidenceFileController::class)
            ->middleware(['signed:relative', 'throttle:240,1'])
            ->where('path', '[A-Za-z0-9_-]+')
            ->name(EvidenceFileUrl::ROUTE);

        /** @var HandlerRegistry $registry */
        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
        // Bloque field-flow (ver FIELD_FLOW_HANDLERS).
        foreach (self::FIELD_FLOW_HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
        // Bloque node-receptions (ver NODE_RECEPTION_HANDLERS).
        foreach (self::NODE_RECEPTION_HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }

        // Configuración estilo Magento: sección de firma del POD.
        $this->app->make(ConfigurationRegistry::class)->register(PodSignatureSection::class);

        // Comandos de ops (no se agendan: manual/ops). Poda de escaneos (C7) y backfill de consistencia que
        // avanza las entregas atascadas en PENDING a LOADED.
        if ($this->app->runningInConsole()) {
            $this->commands([
                PruneScanEventsCommand::class,
                AdvanceStuckDeliveriesCommand::class,
                OpenMissingDeliveriesCommand::class,
                // Siembra idempotente de los 5 motivos de entrega fallida de fábrica en cualquier entorno.
                SeedFailureReasonsCommand::class,
                // Saneo de las paradas de más en rutas no cerradas (ruta del día arrastrada de otros días).
                ReconcileRouteStopsCommand::class,
            ]);
        }
    }
}
