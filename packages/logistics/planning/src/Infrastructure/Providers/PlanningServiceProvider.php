<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Providers;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Support\ServiceProvider;
use Logistics\Coverage\Domain\Contract\MunicipalityLocator;
use Logistics\Planning\Application\Command\AssignShipmentToVehicle\AssignShipmentToVehicle;
use Logistics\Planning\Application\Command\AssignShipmentToVehicle\AssignShipmentToVehicleHandler;
use Logistics\Planning\Application\Command\DeletePlan\DeletePlan;
use Logistics\Planning\Application\Command\DeletePlan\DeletePlanHandler;
use Logistics\Planning\Application\Command\GenerateDailyPlan\GenerateDailyPlan;
use Logistics\Planning\Application\Command\GenerateDailyPlan\GenerateDailyPlanHandler;
use Logistics\Planning\Application\Command\GeneratePlanProposal\GeneratePlanProposal;
use Logistics\Planning\Application\Command\GeneratePlanProposal\GeneratePlanProposalHandler;
use Logistics\Planning\Application\Command\PublishPlan\PublishPlan;
use Logistics\Planning\Application\Command\PublishPlan\PublishPlanHandler;
use Logistics\Planning\Application\Command\ReassignShipmentToVehicle\ReassignShipmentToVehicle;
use Logistics\Planning\Application\Command\ReassignShipmentToVehicle\ReassignShipmentToVehicleHandler;
use Logistics\Planning\Application\Command\RemoveShipmentRequirement\RemoveShipmentRequirement;
use Logistics\Planning\Application\Command\RemoveShipmentRequirement\RemoveShipmentRequirementHandler;
use Logistics\Planning\Application\Command\RemoveStopFromPlan\RemoveStopFromPlan;
use Logistics\Planning\Application\Command\RemoveStopFromPlan\RemoveStopFromPlanHandler;
use Logistics\Planning\Application\Command\RemoveVehicleRestrictions\RemoveVehicleRestrictions;
use Logistics\Planning\Application\Command\RemoveVehicleRestrictions\RemoveVehicleRestrictionsHandler;
use Logistics\Planning\Application\Command\ReoptimizeRoute\ReoptimizeRoute;
use Logistics\Planning\Application\Command\ReoptimizeRoute\ReoptimizeRouteHandler;
use Logistics\Planning\Application\Command\ReorderStops\ReorderStops;
use Logistics\Planning\Application\Command\ReorderStops\ReorderStopsHandler;
use Logistics\Planning\Application\Command\ScheduleReplan\ScheduleReplan;
use Logistics\Planning\Application\Command\ScheduleReplan\ScheduleReplanHandler;
use Logistics\Planning\Application\Command\SetShipmentRequirement\SetShipmentRequirement;
use Logistics\Planning\Application\Command\SetShipmentRequirement\SetShipmentRequirementHandler;
use Logistics\Planning\Application\Command\SetVehicleRestrictions\SetVehicleRestrictions;
use Logistics\Planning\Application\Command\SetVehicleRestrictions\SetVehicleRestrictionsHandler;
use Logistics\Planning\Application\Contract\AutoPublishDecisionJournal;
use Logistics\Planning\Application\Contract\PlanCrewLabels;
use Logistics\Planning\Application\Contract\PlanExecutionStatusReader;
use Logistics\Planning\Application\Contract\RouteOriginLocator;
use Logistics\Planning\Application\Contract\ShipmentPlanningFactsReader;
use Logistics\Planning\Application\Contract\TripCandidateReader;
use Logistics\Planning\Application\Contract\TripVehicleReader;
use Logistics\Planning\Application\Contract\TruckLoadDataProvider;
use Logistics\Planning\Application\Query\CompareRoutingBackends\CompareRoutingBackends;
use Logistics\Planning\Application\Query\CompareRoutingBackends\CompareRoutingBackendsHandler;
use Logistics\Planning\Application\Query\GetDailyPlanRun\GetDailyPlanRun;
use Logistics\Planning\Application\Query\GetDailyPlanRun\GetDailyPlanRunHandler;
use Logistics\Planning\Application\Query\GetPlan\GetPlan;
use Logistics\Planning\Application\Query\GetPlan\GetPlanHandler;
use Logistics\Planning\Application\Query\GetRouteQuality\GetRouteQuality;
use Logistics\Planning\Application\Query\GetRouteQuality\GetRouteQualityHandler;
use Logistics\Planning\Application\Query\GetTruckLoadPlan\GetTruckLoadPlan;
use Logistics\Planning\Application\Query\GetTruckLoadPlan\GetTruckLoadPlanHandler;
use Logistics\Planning\Application\Query\ListPlansByDate\ListPlansByDate;
use Logistics\Planning\Application\Query\ListPlansByDate\ListPlansByDateHandler;
use Logistics\Planning\Application\Query\ListTripCandidates\ListTripCandidates;
use Logistics\Planning\Application\Query\ListTripCandidates\ListTripCandidatesHandler;
use Logistics\Planning\Application\Query\SuggestTripSequence\SuggestTripSequence;
use Logistics\Planning\Application\Query\SuggestTripSequence\SuggestTripSequenceHandler;
use Logistics\Planning\Application\Service\AutoPlanPublisher;
use Logistics\Planning\Application\Service\PlanGeometryRefresher;
use Logistics\Planning\Application\Service\TripBuilderSettings;
use Logistics\Planning\Application\Service\TripMatrixSource;
use Logistics\Planning\Domain\Contract\AutoPlanRunRepository;
use Logistics\Planning\Domain\Contract\AutoPlanSettingsProvider;
use Logistics\Planning\Domain\Contract\CrewShiftRulesProvider;
use Logistics\Planning\Domain\Contract\DailyPlanDispatcher;
use Logistics\Planning\Domain\Contract\FleetAvailabilityProvider;
use Logistics\Planning\Domain\Contract\PendingDeliveryProvider;
use Logistics\Planning\Domain\Contract\PlanningOriginLocator;
use Logistics\Planning\Domain\Contract\PlanRepository;
use Logistics\Planning\Domain\Contract\ReplanBacklogRepository;
use Logistics\Planning\Domain\Contract\RoadMatrixProvider;
use Logistics\Planning\Domain\Contract\RouteComparisonProblemProvider;
use Logistics\Planning\Domain\Contract\RouteGeometryProvider;
use Logistics\Planning\Domain\Contract\RouteLoadProfileProvider;
use Logistics\Planning\Domain\Contract\RouteOptimizer;
use Logistics\Planning\Domain\Contract\RoutingBackend;
use Logistics\Planning\Domain\Contract\RoutingConstraintRepository;
use Logistics\Planning\Domain\Contract\ShipmentCoordinatesProvider;
use Logistics\Planning\Domain\Service\ClarkeWrightSolver;
use Logistics\Planning\Domain\Service\DailyPlanComposer;
use Logistics\Planning\Domain\Service\DepartmentRouteGrouping;
use Logistics\Planning\Domain\Service\PublishGate;
use Logistics\Planning\Domain\Service\RouteSequencer;
use Logistics\Planning\Domain\Service\StraightLineMatrixBuilder;
use Logistics\Planning\Domain\Service\VehicleCompatibility;
use Logistics\Planning\Infrastructure\Adapter\BlackoutAwarePendingDeliveryProvider;
use Logistics\Planning\Infrastructure\Adapter\DbTruckLoadDataProvider;
use Logistics\Planning\Infrastructure\Adapter\EloquentPendingDeliveryProvider;
use Logistics\Planning\Infrastructure\Adapter\EloquentRouteComparisonProblemProvider;
use Logistics\Planning\Infrastructure\Adapter\EloquentRouteLoadProfileProvider;
use Logistics\Planning\Infrastructure\Adapter\EloquentShipmentCoordinatesProvider;
use Logistics\Planning\Infrastructure\Adapter\FleetCrewShiftRulesProvider;
use Logistics\Planning\Infrastructure\Adapter\FleetVehicleAvailabilityProvider;
use Logistics\Planning\Infrastructure\Adapter\NetworkNodeOriginLocator;
use Logistics\Planning\Infrastructure\Adapter\ShipmentBoxReader;
use Logistics\Planning\Infrastructure\Adapter\ShipmentLoadReader;
use Logistics\Planning\Infrastructure\Adapter\VehicleHomeBaseOriginLocator;
use Logistics\Planning\Infrastructure\Outbox\VehicleIncidentReplanningDispatcher;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\BroadcastingAutoPlanRunRepository;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\EloquentAutoPublishDecisionJournal;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\BroadcastingPlanRepository;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\DbRoutingConstraintRepository;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\EloquentAutoPlanRunRepository;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\EloquentPlanRepository;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\EloquentReplanBacklogRepository;
use Logistics\Planning\Infrastructure\Queue\QueuedDailyPlanDispatcher;
use Logistics\Planning\Infrastructure\ReadModel\DbPlanCrewLabels;
use Logistics\Planning\Infrastructure\ReadModel\DbPlanExecutionStatusReader;
use Logistics\Planning\Infrastructure\ReadModel\DbShipmentPlanningFactsReader;
use Logistics\Planning\Infrastructure\ReadModel\DbTripCandidateReader;
use Logistics\Planning\Infrastructure\ReadModel\DbTripVehicleReader;
use Logistics\Planning\Infrastructure\Realtime\PlanCityReader;
use Logistics\Planning\Infrastructure\Realtime\PlanningRealtimeBroadcaster;
use Logistics\Planning\Infrastructure\Routing\BuiltinRouteOptimizer;
use Logistics\Planning\Infrastructure\Routing\BuiltinRoutingBackend;
use Logistics\Planning\Infrastructure\Routing\OsrmRoadMatrixProvider;
use Logistics\Planning\Infrastructure\Routing\OsrmRouteGeometryProvider;
use Logistics\Planning\Infrastructure\Routing\OsrmRouteOptimizer;
use Logistics\Planning\Infrastructure\Routing\OsrmTripRoutingBackend;
use Logistics\Planning\Infrastructure\Routing\VroomRoutingBackend;
use Logistics\Planning\Infrastructure\Settings\ConfiguredAutoPlanSettings;
use Logistics\Planning\Presentation\Console\AutoPlanNightlyCommand;
use Logistics\Planning\Presentation\Console\AutoPublishPlansCommand;
use Logistics\Planning\Presentation\Console\BackfillPlanGeometryCommand;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Shared\Application\Query\QueryBus;
use Psr\Log\LoggerInterface;

/**
 * Registro del bounded context Planificación: propuesta pedido→camión, secuencia, ETA y plan de carga.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class PlanningServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler del contexto (comandos y consultas).
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        GeneratePlanProposal::class => GeneratePlanProposalHandler::class,
        GenerateDailyPlan::class => GenerateDailyPlanHandler::class,
        AssignShipmentToVehicle::class => AssignShipmentToVehicleHandler::class,
        ReassignShipmentToVehicle::class => ReassignShipmentToVehicleHandler::class,
        ReorderStops::class => ReorderStopsHandler::class,
        RemoveStopFromPlan::class => RemoveStopFromPlanHandler::class,
        DeletePlan::class => DeletePlanHandler::class,
        ReoptimizeRoute::class => ReoptimizeRouteHandler::class,
        ScheduleReplan::class => ScheduleReplanHandler::class,
        PublishPlan::class => PublishPlanHandler::class,
        GetPlan::class => GetPlanHandler::class,
        ListPlansByDate::class => ListPlansByDateHandler::class,
        ListTripCandidates::class => ListTripCandidatesHandler::class,
        SuggestTripSequence::class => SuggestTripSequenceHandler::class,
        GetDailyPlanRun::class => GetDailyPlanRunHandler::class,
        GetRouteQuality::class => GetRouteQualityHandler::class,
        GetTruckLoadPlan::class => GetTruckLoadPlanHandler::class,
        CompareRoutingBackends::class => CompareRoutingBackendsHandler::class,
        SetVehicleRestrictions::class => SetVehicleRestrictionsHandler::class,
        RemoveVehicleRestrictions::class => RemoveVehicleRestrictionsHandler::class,
        SetShipmentRequirement::class => SetShipmentRequirementHandler::class,
        RemoveShipmentRequirement::class => RemoveShipmentRequirementHandler::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-planning.php', 'logistics-planning');

        // Tiempo real: el emisor junta lo guardado en una misma transacción y avisa tras el commit. `scoped`
        // (una instancia por request o trabajo) porque guarda lo pendiente en la instancia.
        $this->app->scoped(PlanningRealtimeBroadcaster::class);

        // Los repositorios de planes y de corridas van envueltos en un decorador que avisa cada guardado
        // (`plans.updated` / `planning.run.updated`); sin transporte de tiempo real no hacen nada extra.
        $this->app->bind(PlanRepository::class, static function ($app): PlanRepository {
            return new BroadcastingPlanRepository(
                $app->make(EloquentPlanRepository::class),
                $app->make(PlanningRealtimeBroadcaster::class),
                $app->make(PlanCityReader::class),
            );
        });
        $this->app->bind(ReplanBacklogRepository::class, EloquentReplanBacklogRepository::class);
        $this->app->bind(AutoPlanRunRepository::class, static function ($app): AutoPlanRunRepository {
            return new BroadcastingAutoPlanRunRepository(
                $app->make(EloquentAutoPlanRunRepository::class),
                $app->make(PlanningRealtimeBroadcaster::class),
                $app->make(PlanCityReader::class),
            );
        });

        // Escritor de las restricciones de ruteo (R-04): perfil por camión y requisitos por envío.
        $this->app->bind(RoutingConstraintRepository::class, DbRoutingConstraintRepository::class);

        // Read-side: placa del camión y chofer del día para enriquecer los planes (en lote, sin N+1).
        $this->app->bind(PlanCrewLabels::class, DbPlanCrewLabels::class);

        // Puerto de datos de la página de carga 3D (Truck 3D load): foto del cajón + bultos del plan del
        // día, leídos en lote de flota/planes/líneas/catálogo (solo lectura, tolerante).
        $this->app->bind(TruckLoadDataProvider::class, DbTruckLoadDataProvider::class);

        // Read-side del plan sin identificadores internos y del asistente de viajes: datos legibles y
        // ubicación de los envíos, el camión con su base, y los candidatos por cercanía (todo en lote).
        $this->app->bind(ShipmentPlanningFactsReader::class, DbShipmentPlanningFactsReader::class);
        $this->app->bind(PlanExecutionStatusReader::class, DbPlanExecutionStatusReader::class);
        $this->app->bind(TripVehicleReader::class, DbTripVehicleReader::class);
        $this->app->bind(TripCandidateReader::class, DbTripCandidateReader::class);

        // Parámetros del asistente de viajes, desde la configuración del package (defaults funcionales).
        $this->app->bind(TripBuilderSettings::class, static function ($app): TripBuilderSettings {
            /** @var Config $config */
            $config = $app->make(Config::class);
            /** @var mixed $departTime */
            $departTime = $config->get('logistics-planning.auto_planner.default_depart_time', '07:30');

            return new TripBuilderSettings(
                timezone: (string) $config->get('logistics-planning.trip_builder.timezone', 'America/La_Paz'),
                defaultDepartTime: is_string($departTime) ? trim($departTime) : '07:30',
                averageSpeedKmh: (float) $config->get('logistics-planning.trip_builder.average_speed_kmh', 25.0),
                detourFactor: (float) $config->get('logistics-planning.trip_builder.detour_factor', 1.3),
                serviceMinutes: (int) $config->get('logistics-planning.trip_builder.service_minutes', 10),
                suggestRadiusMeters: (float) $config->get('logistics-planning.trip_builder.suggest_radius_meters', 1500.0),
                sameBlockMeters: (float) $config->get('logistics-planning.trip_builder.same_block_meters', 120.0),
                useRoadMatrix: (bool) $config->get('logistics-planning.trip_builder.road_matrix', true),
                maxStops: (int) $config->get('logistics-planning.trip_builder.max_stops', 150),
                maxCandidates: (int) $config->get('logistics-planning.trip_builder.max_candidates', 200),
            );
        });

        // Matriz del asistente de viajes: el proveedor por carretera existente (OSRM /table, con caché y
        // degradación) pero con un tope de espera CORTO propio, porque corre dentro del request del
        // planificador; si no responde, TripMatrixSource cae al respaldo local determinista.
        $this->app->bind(TripMatrixSource::class, static function ($app): TripMatrixSource {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new TripMatrixSource(
                new OsrmRoadMatrixProvider(
                    $app->make(HttpClient::class),
                    $app->make(Cache::class),
                    (string) $config->get('logistics-planning.osrm_host', 'https://router.project-osrm.org'),
                    max(1, (int) $config->get('logistics-planning.trip_builder.osrm_timeout', 2)),
                    (int) $config->get('logistics-planning.routing.matrix.max_table_coordinates', 100),
                    (int) $config->get('logistics-planning.routing.matrix.cache_ttl', 86400),
                    (float) $config->get('logistics-planning.routing.fallback_speed_kmh', 30.0),
                ),
                $app->make(StraightLineMatrixBuilder::class),
                $app->make(TripBuilderSettings::class),
            );
        });

        // Auto-planificador diario: puertos de lectura (pedidos pendientes y flota disponible),
        // parámetros configurables (settings/config) y encolado asíncrono del cálculo pesado.
        // El proveedor de pendientes se envuelve con el decorador que descarta los pedidos cuyo municipio
        // tiene la fecha del plan bloqueada (feriado u otro motivo): el auto-planificador no planifica
        // entregas en un día bloqueado del municipio correspondiente.
        $this->app->bind(PendingDeliveryProvider::class, function ($app): PendingDeliveryProvider {
            return new BlackoutAwarePendingDeliveryProvider(
                $app->make(EloquentPendingDeliveryProvider::class),
                $app->make(MunicipalityLocator::class),
                $app->make(QueryBus::class),
            );
        });
        $this->app->bind(FleetAvailabilityProvider::class, FleetVehicleAvailabilityProvider::class);

        // Ventana de turno de las tripulaciones (reglas de Flota traducidas a primitivos de Planificación):
        // acota la hora de salida y la duración de cada ruta del auto-planificador.
        $this->app->bind(CrewShiftRulesProvider::class, FleetCrewShiftRulesProvider::class);

        // Lector de la carga real (kg/m3 por línea de envío, con fallback a defaults). `scoped`: una
        // instancia por request/job, así la inspección del esquema de shipment_lines se hace una sola vez.
        $this->app->scoped(ShipmentLoadReader::class);

        // Lector de la caja representativa (L×A×H por envío, máx por eje desde el catálogo) para el empaque
        // volumétrico (F11.5). `scoped`: una instancia por request/job, en línea con ShipmentLoadReader.
        $this->app->scoped(ShipmentBoxReader::class);
        $this->app->bind(AutoPlanSettingsProvider::class, ConfiguredAutoPlanSettings::class);
        $this->app->bind(DailyPlanDispatcher::class, QueuedDailyPlanDispatcher::class);

        // Dispatcher del outbox: ante un incidente MAYOR de camión (execution.vehicle_incident_reported),
        // encola los envíos pendientes para replanificar el día siguiente. Lo compone el relay por eventName.
        $this->app->bind(VehicleIncidentReplanningDispatcher::class);

        // Proveedor de la MATRIZ real por carretera (OSRM /table) con caché en Valkey y degradación a
        // haversine, en lotes para conjuntos grandes. Base del ruteo real (Clarke-Wright, 2-opt).
        $this->app->singleton(RoadMatrixProvider::class, static function ($app): OsrmRoadMatrixProvider {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new OsrmRoadMatrixProvider(
                $app->make(HttpClient::class),
                $app->make(Cache::class),
                (string) $config->get('logistics-planning.osrm_host', 'https://router.project-osrm.org'),
                (int) $config->get('logistics-planning.osrm_timeout', 5),
                (int) $config->get('logistics-planning.routing.matrix.max_table_coordinates', 100),
                (int) $config->get('logistics-planning.routing.matrix.cache_ttl', 86400),
                (float) $config->get('logistics-planning.routing.fallback_speed_kmh', 30.0),
            );
        });

        // Proveedor de la GEOMETRÍA por calles (OSRM /route) que se persiste con el plan; degrada a la
        // línea recta entre paradas si el ruteador no responde.
        $this->app->singleton(RouteGeometryProvider::class, static function ($app): OsrmRouteGeometryProvider {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new OsrmRouteGeometryProvider(
                $app->make(HttpClient::class),
                (string) $config->get('logistics-planning.osrm_host', 'https://router.project-osrm.org'),
                (int) $config->get('logistics-planning.osrm_timeout', 5),
                (float) $config->get('logistics-planning.routing.fallback_speed_kmh', 30.0),
            );
        });

        // Resolución del nodo CD de origen (contexto Red) para usarlo de depósito en la matriz/geometría.
        $this->app->bind(PlanningOriginLocator::class, NetworkNodeOriginLocator::class);

        // Punto de salida POR VEHÍCULO: su sede/almacén base (su carrier_hub si es de transportadora), leído
        // de Flota. El refrescador de geometría lo PREFIERE sobre el depósito global, para que la polilínea
        // del plan arranque donde arranca ese camión.
        $this->app->bind(RouteOriginLocator::class, VehicleHomeBaseOriginLocator::class);

        // Coordenadas de los envíos (contexto Envíos) para recalcular la geometría de un plan existente.
        $this->app->bind(ShipmentCoordinatesProvider::class, EloquentShipmentCoordinatesProvider::class);

        // Se bindea explícito: los handlers lo reciben como parámetro opcional (`?PlanGeometryRefresher =
        // null`) y el contenedor no autoinyecta un opcional que no esté registrado.
        $this->app->bind(PlanGeometryRefresher::class);

        // Auto-publicación (Fase 3.2): la PublishGate es dominio puro (sin dependencias) y el publicador
        // compone repositorio de planes, flota, carga y el bus de comandos (todos ya ligados arriba).
        $this->app->bind(PublishGate::class);
        $this->app->bind(AutoPlanPublisher::class);

        // Bitácora de decisiones de auto-publicación (B1): registro consultable auto-publicado vs retenido,
        // con confianza y señales, para medir la autonomía del auto-planner. Append-only (upsert por día).
        $this->app->bind(AutoPublishDecisionJournal::class, EloquentAutoPublishDecisionJournal::class);

        // Optimizador de ORDEN por camión (contrato RouteOptimizer, usado por la propuesta manual). Se
        // elige por el mismo backend configurado: builtin (matriz + 2-opt), osrm_trip (OSRM /trip) o, para
        // vroom, el builtin (VROOM resuelve el VRP completo, no el orden de un solo camión suelto).
        $this->app->bind(RouteOptimizer::class, function ($app): RouteOptimizer {
            return match ($this->backendName($app)) {
                'osrm_trip' => $this->osrmRouteOptimizer($app),
                default => new BuiltinRouteOptimizer(
                    $app->make(RoadMatrixProvider::class),
                    $app->make(RouteSequencer::class),
                ),
            };
        });

        // Backend ENCHUFABLE del auto-planificador (contrato RoutingBackend): asigna paradas a camiones,
        // ordena, calcula ETA y geometría. Seleccionado por configuración.
        $this->app->bind(RoutingBackend::class, function ($app): RoutingBackend {
            return match ($this->backendName($app)) {
                'osrm_trip' => new OsrmTripRoutingBackend(
                    $app->make(DailyPlanComposer::class),
                    $this->osrmRouteOptimizer($app),
                    $app->make(RouteGeometryProvider::class),
                ),
                'vroom' => $this->vroomRoutingBackend($app),
                default => $this->builtinRoutingBackend($app),
            };
        });

        // Métricas de calidad de ruta (R-06): puerta de lectura de carga de envíos y capacidad del camión.
        $this->app->bind(RouteLoadProfileProvider::class, EloquentRouteLoadProfileProvider::class);

        // Reconstrucción del problema de un plan para comparar backends (R-06).
        $this->app->bind(RouteComparisonProblemProvider::class, EloquentRouteComparisonProblemProvider::class);

        // Handler de comparación de backends (R-06): recibe los TRES backends nombrados (builtin/osrm/vroom)
        // para correrlos sobre el mismo plan, más el costo/km configurable. Se bindea a mano por el array.
        $this->app->bind(CompareRoutingBackendsHandler::class, function ($app): CompareRoutingBackendsHandler {
            /** @var Config $config */
            $config = $app->make(Config::class);

            $backends = [
                'builtin' => $this->builtinRoutingBackend($app),
                'osrm_trip' => new OsrmTripRoutingBackend(
                    $app->make(DailyPlanComposer::class),
                    $this->osrmRouteOptimizer($app),
                    $app->make(RouteGeometryProvider::class),
                ),
                'vroom' => $this->vroomRoutingBackend($app),
            ];

            return new CompareRoutingBackendsHandler(
                $app->make(RouteComparisonProblemProvider::class),
                $app->make(AutoPlanSettingsProvider::class),
                $backends,
                (int) $config->get('logistics-planning.routing.quality.cost_per_km_cents', 350),
                (string) $config->get('logistics-planning.routing.quality.currency', 'BOB'),
            );
        });
    }

    /**
     * Nombre del backend de ruteo configurado (builtin por defecto).
     */
    private function backendName(Application $app): string
    {
        /** @var Config $config */
        $config = $app->make(Config::class);

        return (string) $config->get('logistics-planning.routing.backend', 'builtin');
    }

    private function osrmRouteOptimizer(Application $app): OsrmRouteOptimizer
    {
        /** @var Config $config */
        $config = $app->make(Config::class);

        return new OsrmRouteOptimizer(
            (string) $config->get('logistics-planning.osrm_host', 'https://router.project-osrm.org'),
            (int) $config->get('logistics-planning.osrm_timeout', 5),
        );
    }

    private function builtinRoutingBackend(Application $app): BuiltinRoutingBackend
    {
        return new BuiltinRoutingBackend(
            $app->make(RoadMatrixProvider::class),
            $app->make(RouteGeometryProvider::class),
            $app->make(ClarkeWrightSolver::class),
            $app->make(RouteSequencer::class),
            $app->make(DepartmentRouteGrouping::class),
            $app->make(VehicleCompatibility::class),
        );
    }

    private function vroomRoutingBackend(Application $app): VroomRoutingBackend
    {
        /** @var Config $config */
        $config = $app->make(Config::class);
        /** @var mixed $vroomUrl */
        $vroomUrl = $config->get('logistics-planning.routing.vroom_url');

        return new VroomRoutingBackend(
            $app->make(HttpClient::class),
            $app->make(RouteGeometryProvider::class),
            $app->make(DepartmentRouteGrouping::class),
            $this->builtinRoutingBackend($app),
            $app->make(LoggerInterface::class),
            is_string($vroomUrl) ? $vroomUrl : null,
            (int) $config->get('logistics-planning.osrm_timeout', 5),
            (bool) $config->get('logistics-planning.routing.vroom.time_windows', true),
            (bool) $config->get('logistics-planning.routing.vroom.capacity', true),
        );
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillPlanGeometryCommand::class,
                AutoPlanNightlyCommand::class,
                AutoPublishPlansCommand::class,
            ]);
        }

        /** @var HandlerRegistry $registry */
        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
    }
}
