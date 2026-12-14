<?php

declare(strict_types=1);

namespace Logistics\Fleet\Infrastructure\Providers;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\ServiceProvider;
use Logistics\Fleet\Application\Command\AlertExpiringDocuments\AlertExpiringDocuments;
use Logistics\Fleet\Application\Command\AlertExpiringDocuments\AlertExpiringDocumentsHandler;
use Logistics\Fleet\Application\Command\AssembleCrew\AssembleCrew;
use Logistics\Fleet\Application\Command\AssembleCrew\AssembleCrewHandler;
use Logistics\Fleet\Application\Command\ChangeVehicleStatus\ChangeVehicleStatus;
use Logistics\Fleet\Application\Command\ChangeVehicleStatus\ChangeVehicleStatusHandler;
use Logistics\Fleet\Application\Command\ClearVehicleFitness\ClearVehicleFitness;
use Logistics\Fleet\Application\Command\ClearVehicleFitness\ClearVehicleFitnessHandler;
use Logistics\Fleet\Application\Command\ConductPreTripChecklist\ConductPreTripChecklist;
use Logistics\Fleet\Application\Command\ConductPreTripChecklist\ConductPreTripChecklistHandler;
use Logistics\Fleet\Application\Command\DedicateVehicle\DedicateVehicle;
use Logistics\Fleet\Application\Command\DedicateVehicle\DedicateVehicleHandler;
use Logistics\Fleet\Application\Command\DefineChecklistTemplate\DefineChecklistTemplate;
use Logistics\Fleet\Application\Command\DefineChecklistTemplate\DefineChecklistTemplateHandler;
use Logistics\Fleet\Application\Command\DisbandCrew\DisbandCrew;
use Logistics\Fleet\Application\Command\DisbandCrew\DisbandCrewHandler;
use Logistics\Fleet\Application\Command\RegisterDocument\RegisterDocument;
use Logistics\Fleet\Application\Command\RegisterDocument\RegisterDocumentHandler;
use Logistics\Fleet\Application\Command\RegisterDriver\RegisterDriver;
use Logistics\Fleet\Application\Command\RegisterDriver\RegisterDriverHandler;
use Logistics\Fleet\Application\Command\RegisterHelper\RegisterHelper;
use Logistics\Fleet\Application\Command\RegisterHelper\RegisterHelperHandler;
use Logistics\Fleet\Application\Command\RegisterVehicle\RegisterVehicle;
use Logistics\Fleet\Application\Command\RegisterVehicle\RegisterVehicleHandler;
use Logistics\Fleet\Application\Command\SetHelperAvailability\SetHelperAvailability;
use Logistics\Fleet\Application\Command\SetHelperAvailability\SetHelperAvailabilityHandler;
use Logistics\Fleet\Application\Command\UpdateDriverProfile\UpdateDriverProfile;
use Logistics\Fleet\Application\Command\UpdateDriverProfile\UpdateDriverProfileHandler;
use Logistics\Fleet\Application\Command\UpdateHelperProfile\UpdateHelperProfile;
use Logistics\Fleet\Application\Command\UpdateHelperProfile\UpdateHelperProfileHandler;
use Logistics\Fleet\Application\Command\UpdateVehicleProfile\UpdateVehicleProfile;
use Logistics\Fleet\Application\Command\UpdateVehicleProfile\UpdateVehicleProfileHandler;
use Logistics\Fleet\Application\Contract\CrewDirectory;
use Logistics\Fleet\Application\Contract\CrewReconciler;
use Logistics\Fleet\Application\Contract\DepartureRouteReader;
use Logistics\Fleet\Application\Contract\VehicleSnapshotReader;
use Logistics\Fleet\Application\Query\GetChecklistTemplate\GetChecklistTemplate;
use Logistics\Fleet\Application\Query\GetChecklistTemplate\GetChecklistTemplateHandler;
use Logistics\Fleet\Application\Query\GetDriverHistory\GetDriverHistory;
use Logistics\Fleet\Application\Query\GetDriverHistory\GetDriverHistoryHandler;
use Logistics\Fleet\Application\Query\GetLatestPreTripChecklist\GetLatestPreTripChecklist;
use Logistics\Fleet\Application\Query\GetLatestPreTripChecklist\GetLatestPreTripChecklistHandler;
use Logistics\Fleet\Application\Query\GetMyCrew\GetMyCrew;
use Logistics\Fleet\Application\Query\GetMyCrew\GetMyCrewHandler;
use Logistics\Fleet\Application\Query\GetVehicleFitness\GetVehicleFitness;
use Logistics\Fleet\Application\Query\GetVehicleFitness\GetVehicleFitnessHandler;
use Logistics\Fleet\Application\Query\GetVehicleSnapshot\GetVehicleSnapshot;
use Logistics\Fleet\Application\Query\GetVehicleSnapshot\GetVehicleSnapshotHandler;
use Logistics\Fleet\Application\Query\ListCrews\ListCrews;
use Logistics\Fleet\Application\Query\ListCrews\ListCrewsHandler;
use Logistics\Fleet\Application\Query\ListDocuments\ListDocuments;
use Logistics\Fleet\Application\Query\ListDocuments\ListDocumentsHandler;
use Logistics\Fleet\Application\Query\ListDrivers\ListDrivers;
use Logistics\Fleet\Application\Query\ListDrivers\ListDriversHandler;
use Logistics\Fleet\Application\Query\ListExpiringDocuments\ListExpiringDocuments;
use Logistics\Fleet\Application\Query\ListExpiringDocuments\ListExpiringDocumentsHandler;
use Logistics\Fleet\Application\Query\ListHelpers\ListHelpers;
use Logistics\Fleet\Application\Query\ListHelpers\ListHelpersHandler;
use Logistics\Fleet\Application\Query\ListPreTripChecklists\ListPreTripChecklists;
use Logistics\Fleet\Application\Query\ListPreTripChecklists\ListPreTripChecklistsHandler;
use Logistics\Fleet\Application\Query\ListVehicles\ListVehicles;
use Logistics\Fleet\Application\Query\ListVehicles\ListVehiclesHandler;
use Logistics\Fleet\Domain\Contract\ChecklistTemplateRepository;
use Logistics\Fleet\Domain\Contract\CrewRepository;
use Logistics\Fleet\Domain\Contract\CrewRoster;
use Logistics\Fleet\Domain\Contract\DocumentExpiryPolicy;
use Logistics\Fleet\Domain\Contract\DocumentRepository;
use Logistics\Fleet\Domain\Contract\DriverRepository;
use Logistics\Fleet\Domain\Contract\FleetLabelReader;
use Logistics\Fleet\Domain\Contract\HelperRepository;
use Logistics\Fleet\Domain\Contract\PreTripInspectionRepository;
use Logistics\Fleet\Domain\Contract\ShiftRulesPolicy;
use Logistics\Fleet\Domain\Contract\VehicleFitnessLog;
use Logistics\Fleet\Domain\Contract\VehicleRepository;
use Logistics\Fleet\Domain\ValueObject\ShiftRules;
use Logistics\Fleet\Infrastructure\Outbox\VehicleIncidentFleetDispatcher;
use Logistics\Fleet\Infrastructure\Persistence\DbCrewReconciler;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentChecklistTemplateRepository;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentCrewRepository;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentCrewRoster;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentDocumentRepository;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentDriverRepository;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentFleetLabelReader;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentHelperRepository;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentPreTripInspectionRepository;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentVehicleFitnessLog;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Repository\EloquentVehicleRepository;
use Logistics\Fleet\Infrastructure\ReadModel\DbCrewDirectory;
use Logistics\Fleet\Infrastructure\ReadModel\DbDepartureRouteReader;
use Logistics\Fleet\Infrastructure\ReadModel\DbVehicleSnapshotReader;
use Logistics\Fleet\Infrastructure\Settings\SettingsDocumentExpiryPolicy;
use Logistics\Fleet\Infrastructure\Settings\SettingsShiftRulesPolicy;
use Logistics\Fleet\Presentation\Console\AlertExpiringDocumentsCommand;
use Logistics\Fleet\Presentation\Console\ReconcileCrewsCommand;
use Logistics\Fleet\Presentation\Filament\Configuration\CrewShiftsSection;
use Logistics\Fleet\Presentation\Filament\Configuration\DocumentAlertsSection;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationRegistry;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Registro del bounded context Flota y tripulación.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class FleetServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        RegisterVehicle::class => RegisterVehicleHandler::class,
        ChangeVehicleStatus::class => ChangeVehicleStatusHandler::class,
        // Dedicación de un camión a un cliente corporativo (OLA 1.2, D6).
        DedicateVehicle::class => DedicateVehicleHandler::class,
        RegisterDriver::class => RegisterDriverHandler::class,
        RegisterHelper::class => RegisterHelperHandler::class,
        SetHelperAvailability::class => SetHelperAvailabilityHandler::class,
        UpdateDriverProfile::class => UpdateDriverProfileHandler::class,
        UpdateHelperProfile::class => UpdateHelperProfileHandler::class,
        UpdateVehicleProfile::class => UpdateVehicleProfileHandler::class,
        AssembleCrew::class => AssembleCrewHandler::class,
        DisbandCrew::class => DisbandCrewHandler::class,
        ListCrews::class => ListCrewsHandler::class,
        ConductPreTripChecklist::class => ConductPreTripChecklistHandler::class,
        RegisterDocument::class => RegisterDocumentHandler::class,
        ListVehicles::class => ListVehiclesHandler::class,
        ListDrivers::class => ListDriversHandler::class,
        ListHelpers::class => ListHelpersHandler::class,
        ListPreTripChecklists::class => ListPreTripChecklistsHandler::class,
        ListDocuments::class => ListDocumentsHandler::class,
        ListExpiringDocuments::class => ListExpiringDocumentsHandler::class,
        GetDriverHistory::class => GetDriverHistoryHandler::class,
        GetMyCrew::class => GetMyCrewHandler::class,
        AlertExpiringDocuments::class => AlertExpiringDocumentsHandler::class,
        // Plantilla del checklist y aptitud para despachar (auditoría #27).
        DefineChecklistTemplate::class => DefineChecklistTemplateHandler::class,
        ClearVehicleFitness::class => ClearVehicleFitnessHandler::class,
        GetChecklistTemplate::class => GetChecklistTemplateHandler::class,
        GetVehicleFitness::class => GetVehicleFitnessHandler::class,
        GetLatestPreTripChecklist::class => GetLatestPreTripChecklistHandler::class,
        // Foto del vehículo (id, placa, estado) que consume la puerta de ejecución al asignar un camión,
        // para que esa Presentation no lea `fleet_vehicles` directo (meta extraíble a microservicio).
        GetVehicleSnapshot::class => GetVehicleSnapshotHandler::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/fleet.php', 'fleet');

        $this->app->bind(VehicleRepository::class, EloquentVehicleRepository::class);
        $this->app->bind(DriverRepository::class, EloquentDriverRepository::class);
        $this->app->bind(HelperRepository::class, EloquentHelperRepository::class);
        $this->app->bind(CrewRepository::class, EloquentCrewRepository::class);
        // Planilla del día: bloqueo por fecha, ocupante del camión y baja con rastro (un chofer = un camión
        // por día, un camión = una tripulación por día).
        $this->app->bind(CrewRoster::class, static fn ($app): EloquentCrewRoster => new EloquentCrewRoster($app['db']->connection()));
        // Saneo de tripulaciones duplicadas de datos viejos (comando logistics:fleet:reconcile-crews).
        $this->app->bind(CrewReconciler::class, static fn ($app): DbCrewReconciler => new DbCrewReconciler($app['db']->connection()));
        // Lado lectura de tripulaciones (listado con nombres y placa) + baja de la asignación.
        $this->app->bind(CrewDirectory::class, static fn ($app): DbCrewDirectory => new DbCrewDirectory($app['db']));
        // Salidas (rutas de reparto) del día: lectura cross-context para la tripulación vigente del chofer.
        $this->app->bind(DepartureRouteReader::class, static fn ($app): DbDepartureRouteReader => new DbDepartureRouteReader($app['db']));
        // Foto del vehículo (id, placa, estado) para la puerta de ejecución, sin acoplarla a `fleet_vehicles`.
        $this->app->bind(VehicleSnapshotReader::class, static fn ($app): DbVehicleSnapshotReader => new DbVehicleSnapshotReader($app->make(ConnectionInterface::class)));
        $this->app->bind(PreTripInspectionRepository::class, EloquentPreTripInspectionRepository::class);
        $this->app->bind(FleetLabelReader::class, EloquentFleetLabelReader::class);
        $this->app->bind(DocumentRepository::class, EloquentDocumentRepository::class);
        $this->app->bind(ChecklistTemplateRepository::class, EloquentChecklistTemplateRepository::class);
        $this->app->bind(VehicleFitnessLog::class, EloquentVehicleFitnessLog::class);

        // Política de ventana de alerta de vencimiento: la lee de settings (versionado) por el QueryBus,
        // con respaldo por config (fleet.expiry_alert_days). Así el umbral es configurable sin tocar código.
        $this->app->bind(DocumentExpiryPolicy::class, function ($app): SettingsDocumentExpiryPolicy {
            return new SettingsDocumentExpiryPolicy(
                $app->make(QueryBus::class),
                (int) $app['config']->get('fleet.expiry_alert_days', 30),
            );
        });

        // Reglas de turnos y descansos: respaldo por config (fleet.shift), sobreescribible por settings
        // (versionado) vía el QueryBus. Se validan al armar una tripulación con turno.
        $this->app->bind(ShiftRulesPolicy::class, function ($app): SettingsShiftRulesPolicy {
            /** @var array{max_daily_hours: float|int, earliest_start_hour: float|int, latest_end_hour: float|int, min_rest_hours: float|int} $shift */
            $shift = $app['config']->get('fleet.shift', []);

            return new SettingsShiftRulesPolicy(
                $app->make(QueryBus::class),
                ShiftRules::fromHours(
                    (float) ($shift['max_daily_hours'] ?? 10),
                    (float) ($shift['earliest_start_hour'] ?? 5),
                    (float) ($shift['latest_end_hour'] ?? 22),
                    (float) ($shift['min_rest_hours'] ?? 10),
                ),
            );
        });

        // Dispatcher del outbox: ante un incidente MAYOR de camión (execution.vehicle_incident_reported),
        // deja el vehículo fuera de servicio. Lo compone el integrador en el relay por eventName.
        $this->app->bind(VehicleIncidentFleetDispatcher::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');
        // Vistas blade del admin del contexto (p. ej. la página de historial del chofer).
        $this->loadViewsFrom(__DIR__.'/../../../resources/views', 'logistics-fleet');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }

        // Secciones de la pantalla «Configuración» (estilo Magento) que aporta el contexto Flota.
        $configuration = $this->app->make(ConfigurationRegistry::class);
        $configuration->register(DocumentAlertsSection::class);
        $configuration->register(CrewShiftsSection::class);

        // Barrido programado de documentos por vencer / vencidos (lo agenda routes/console.php).
        if ($this->app->runningInConsole()) {
            $this->commands([AlertExpiringDocumentsCommand::class, ReconcileCrewsCommand::class]);
        }
    }
}
