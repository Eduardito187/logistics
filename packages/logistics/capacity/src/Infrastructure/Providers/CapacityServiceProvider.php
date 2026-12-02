<?php

declare(strict_types=1);

namespace Logistics\Capacity\Infrastructure\Providers;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\ServiceProvider;
use Logistics\Capacity\Application\Command\ActivateCapacityWindow\ActivateCapacityWindowCommand;
use Logistics\Capacity\Application\Command\ActivateCapacityWindow\ActivateCapacityWindowHandler;
use Logistics\Capacity\Application\Command\BlockDispatchDay\BlockDispatchDayCommand;
use Logistics\Capacity\Application\Command\BlockDispatchDay\BlockDispatchDayHandler;
use Logistics\Capacity\Application\Command\BlockDispatchSlot\BlockDispatchSlotCommand;
use Logistics\Capacity\Application\Command\BlockDispatchSlot\BlockDispatchSlotHandler;
use Logistics\Capacity\Application\Command\ConsumeCapacity\ConsumeCapacityCommand;
use Logistics\Capacity\Application\Command\ConsumeCapacity\ConsumeCapacityHandler;
use Logistics\Capacity\Application\Command\DefineCapacity\DefineCapacityCommand;
use Logistics\Capacity\Application\Command\DefineCapacity\DefineCapacityHandler;
use Logistics\Capacity\Application\Command\ReleaseCapacity\ReleaseCapacityCommand;
use Logistics\Capacity\Application\Command\ReleaseCapacity\ReleaseCapacityHandler;
use Logistics\Capacity\Application\Command\UnblockDispatchDay\UnblockDispatchDayCommand;
use Logistics\Capacity\Application\Command\UnblockDispatchDay\UnblockDispatchDayHandler;
use Logistics\Capacity\Application\Command\UnblockDispatchSlot\UnblockDispatchSlotCommand;
use Logistics\Capacity\Application\Command\UnblockDispatchSlot\UnblockDispatchSlotHandler;
use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Capacity\Application\Query\CheckDispatchDay\CheckDispatchDayHandler;
use Logistics\Capacity\Application\Query\CheckDispatchDay\CheckDispatchDayQuery;
use Logistics\Capacity\Application\Query\CheckDispatchSlot\CheckDispatchSlotHandler;
use Logistics\Capacity\Application\Query\CheckDispatchSlot\CheckDispatchSlotQuery;
use Logistics\Capacity\Application\Query\GetActivationOptions\GetActivationOptionsHandler;
use Logistics\Capacity\Application\Query\GetActivationOptions\GetActivationOptionsQuery;
use Logistics\Capacity\Application\Query\GetActiveHorizon\GetActiveHorizonHandler;
use Logistics\Capacity\Application\Query\GetActiveHorizon\GetActiveHorizonQuery;
use Logistics\Capacity\Application\Query\GetAvailableCapacity\GetAvailableCapacityHandler;
use Logistics\Capacity\Application\Query\GetAvailableCapacity\GetAvailableCapacityQuery;
use Logistics\Capacity\Application\Query\GetCapacityRuleset\GetCapacityRulesetHandler;
use Logistics\Capacity\Application\Query\GetCapacityRuleset\GetCapacityRulesetQuery;
use Logistics\Capacity\Application\Query\GetDeliveryCalendarDay\GetDeliveryCalendarDayHandler;
use Logistics\Capacity\Application\Query\GetDeliveryCalendarDay\GetDeliveryCalendarDayQuery;
use Logistics\Capacity\Application\Query\GetEffectiveCapacity\GetEffectiveCapacityHandler;
use Logistics\Capacity\Application\Query\GetEffectiveCapacity\GetEffectiveCapacityQuery;
use Logistics\Capacity\Application\Query\GetReceivingDockCalendar\GetReceivingDockCalendarHandler;
use Logistics\Capacity\Application\Query\GetReceivingDockCalendar\GetReceivingDockCalendarQuery;
use Logistics\Capacity\Application\Query\ListBlackoutDays\ListBlackoutDaysHandler;
use Logistics\Capacity\Application\Query\ListBlackoutDays\ListBlackoutDaysQuery;
use Logistics\Capacity\Application\Query\ListBucketsByDate\ListBucketsByDateHandler;
use Logistics\Capacity\Application\Query\ListBucketsByDate\ListBucketsByDateQuery;
use Logistics\Capacity\Application\Query\ListServiceShifts\ListServiceShiftsHandler;
use Logistics\Capacity\Application\Query\ListServiceShifts\ListServiceShiftsQuery;
use Logistics\Capacity\Domain\Contract\ActiveHorizonRepository;
use Logistics\Capacity\Domain\Contract\CapacityActivationDispatcher;
use Logistics\Capacity\Domain\Contract\CapacityRepository;
use Logistics\Capacity\Domain\Contract\CapacityRuleProvider;
use Logistics\Capacity\Domain\Contract\CapacityRulesetProvider;
use Logistics\Capacity\Domain\Contract\DispatchBlackoutRepository;
use Logistics\Capacity\Domain\Contract\DispatchBlackoutSlotRepository;
use Logistics\Capacity\Infrastructure\Cache\CacheInvalidatingCapacityRepository;
use Logistics\Capacity\Infrastructure\Persistence\Eloquent\EloquentActiveHorizonRepository;
use Logistics\Capacity\Infrastructure\Persistence\Eloquent\EloquentCapacityRepository;
use Logistics\Capacity\Infrastructure\Persistence\Eloquent\EloquentDispatchBlackoutRepository;
use Logistics\Capacity\Infrastructure\Persistence\Eloquent\EloquentDispatchBlackoutSlotRepository;
use Logistics\Capacity\Infrastructure\Queue\QueuedCapacityActivationDispatcher;
use Logistics\Capacity\Infrastructure\Settings\ConfiguredCapacityRuleProvider;
use Logistics\Capacity\Infrastructure\Settings\SettingsCapacityRulesetProvider;
use Logistics\Capacity\Infrastructure\Settings\SettingsShiftCatalog;
use Logistics\Capacity\Presentation\Console\GenerateDispatchCalendarCommand;
use Logistics\Capacity\Presentation\Filament\Configuration\CarrierShiftsSection;
use Logistics\Capacity\Presentation\Filament\Configuration\DeliveryShiftsSection;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationRegistry;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Capacity: cupos en unidades de capacidad.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class CapacityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-capacity.php', 'logistics-capacity');

        // Repositorio de cupos envuelto por el decorador que invalida por evento (frente E — escala):
        // guarda igual que el Eloquent y, tras cada save, sube el contador de generación del día para
        // dejar fríos los caches que derivan de la capacidad (p. ej. las franjas disponibles de promise).
        // No cachea lecturas, así los locks pesimistas del consumo siguen golpeando la base intactos.
        $this->app->bind(CapacityRepository::class, function ($app): CapacityRepository {
            return new CacheInvalidatingCapacityRepository(
                $app->make(EloquentCapacityRepository::class),
                $app->make(CacheRepository::class),
            );
        });

        // Reglas de cupo configurables (P2-CAP-03). Hoy las sirve la config del package; el día que
        // pasen a logistics/settings se reemplaza solo este binding, sin tocar dominio ni handlers.
        $this->app->bind(CapacityRuleProvider::class, ConfiguredCapacityRuleProvider::class);

        // Conjunto completo de reglas de cupo versionadas (C-CAP-01): se leen de la config versionada de
        // logistics/settings (clave capacity.dispatch_rules) y, si no hay versión publicada, de la config
        // del package. Es el puerto que usan el generador de calendario y el editor de reglas del admin.
        $this->app->bind(CapacityRulesetProvider::class, SettingsCapacityRulesetProvider::class);

        // Feriados/bloqueos de despacho y horizonte activo de cupos por municipio (calendario de 7 días):
        // sus puertos de persistencia se resuelven a las implementaciones Eloquent.
        $this->app->bind(DispatchBlackoutRepository::class, EloquentDispatchBlackoutRepository::class);
        // Franjas horarias bloqueadas (bloqueo por slot, no por día entero): su puerto de persistencia se
        // resuelve a la implementación Eloquent.
        $this->app->bind(DispatchBlackoutSlotRepository::class, EloquentDispatchBlackoutSlotRepository::class);
        $this->app->bind(ActiveHorizonRepository::class, EloquentActiveHorizonRepository::class);

        // Activación por rango: el puerto de encolado se resuelve al dispatcher que empuja el job a la cola.
        $this->app->bind(CapacityActivationDispatcher::class, QueuedCapacityActivationDispatcher::class);

        // Catálogo de turnos de servicio por municipio y ámbito (entrega|transportadora): el puerto de
        // lectura se resuelve al adaptador que lee la configuración versionada de logistics/settings.
        $this->app->bind(ShiftCatalog::class, SettingsShiftCatalog::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        // Vistas del contexto (el calendario de despacho del admin vive en resources/views).
        $this->loadViewsFrom(__DIR__.'/../../../resources/views', 'logistics-capacity');

        $this->publishes([
            __DIR__.'/../../../config/logistics-capacity.php' => config_path('logistics-capacity.php'),
        ], 'logistics-capacity-config');

        // Los handlers se registran contra el HandlerRegistry singleton del núcleo compartido.
        // El bus los resuelve del contenedor, así reciben sus dependencias inyectadas.
        $registry = $this->app->make(HandlerRegistry::class);
        $registry->register(DefineCapacityCommand::class, DefineCapacityHandler::class);
        $registry->register(ConsumeCapacityCommand::class, ConsumeCapacityHandler::class);
        $registry->register(ReleaseCapacityCommand::class, ReleaseCapacityHandler::class);
        // Calendario de 7 días: feriados/bloqueos y activación de cupos por rango y municipio.
        $registry->register(BlockDispatchDayCommand::class, BlockDispatchDayHandler::class);
        $registry->register(UnblockDispatchDayCommand::class, UnblockDispatchDayHandler::class);
        // Bloqueo por FRANJA horaria (sin bloquear el día entero).
        $registry->register(BlockDispatchSlotCommand::class, BlockDispatchSlotHandler::class);
        $registry->register(UnblockDispatchSlotCommand::class, UnblockDispatchSlotHandler::class);
        $registry->register(ActivateCapacityWindowCommand::class, ActivateCapacityWindowHandler::class);
        $registry->register(GetAvailableCapacityQuery::class, GetAvailableCapacityHandler::class);
        $registry->register(GetEffectiveCapacityQuery::class, GetEffectiveCapacityHandler::class);
        $registry->register(ListBucketsByDateQuery::class, ListBucketsByDateHandler::class);
        // Espejo de recepción (marketplace/inbound): lectura del calendario de andenes por almacén/día.
        $registry->register(GetReceivingDockCalendarQuery::class, GetReceivingDockCalendarHandler::class);
        $registry->register(GetCapacityRulesetQuery::class, GetCapacityRulesetHandler::class);
        $registry->register(CheckDispatchDayQuery::class, CheckDispatchDayHandler::class);
        // Disponibilidad de una FRANJA concreta (día o franja bloqueada) y el calendario de entregas del día.
        $registry->register(CheckDispatchSlotQuery::class, CheckDispatchSlotHandler::class);
        $registry->register(GetDeliveryCalendarDayQuery::class, GetDeliveryCalendarDayHandler::class);
        $registry->register(ListBlackoutDaysQuery::class, ListBlackoutDaysHandler::class);
        $registry->register(GetActiveHorizonQuery::class, GetActiveHorizonHandler::class);
        // Catálogo para activar cupos desde la app (franjas, unidades y ventanas por defecto).
        $registry->register(GetActivationOptionsQuery::class, GetActivationOptionsHandler::class);
        // Turnos de servicio configurados por municipio y ámbito (entrega|transportadora).
        $registry->register(ListServiceShiftsQuery::class, ListServiceShiftsHandler::class);

        // Secciones de la pantalla «Configuration» (estilo Magento) que aporta Capacity: catálogo de
        // turnos por municipio para entregas y para transportadoras. Se registran en el registro de
        // settings sin que settings conozca estas claves (cada contexto declara las suyas).
        $configuration = $this->app->make(ConfigurationRegistry::class);
        $configuration->register(DeliveryShiftsSection::class);
        $configuration->register(CarrierShiftsSection::class);

        // El generador del calendario de cupos NO se despacha por el bus (orquesta DefineCapacity, cada
        // uno en su transacción); se expone como comando de consola que invoca su handler directo.
        if ($this->app->runningInConsole()) {
            $this->commands([GenerateDispatchCalendarCommand::class]);
        }
    }
}
