<?php

declare(strict_types=1);

namespace Logistics\Network\Infrastructure\Providers;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\ServiceProvider;
use Logistics\Network\Application\Command\DeactivateNode\DeactivateNodeCommand;
use Logistics\Network\Application\Command\DeactivateNode\DeactivateNodeHandler;
use Logistics\Network\Application\Command\DefineLeg\DefineLegCommand;
use Logistics\Network\Application\Command\DefineLeg\DefineLegHandler;
use Logistics\Network\Application\Command\RegisterNode\RegisterNodeCommand;
use Logistics\Network\Application\Command\RegisterNode\RegisterNodeHandler;
use Logistics\Network\Application\Command\RegisterReceivingDock\RegisterReceivingDockCommand;
use Logistics\Network\Application\Command\RegisterReceivingDock\RegisterReceivingDockHandler;
use Logistics\Network\Application\Command\RemoveLeg\RemoveLegCommand;
use Logistics\Network\Application\Command\RemoveLeg\RemoveLegHandler;
use Logistics\Network\Application\Contract\CarrierHandoffHubReader;
use Logistics\Network\Application\Contract\CityCatalogReader;
use Logistics\Network\Application\Contract\ItineraryPlanner;
use Logistics\Network\Application\Contract\NetworkGraphReader;
use Logistics\Network\Application\Contract\NetworkNodeDirectory;
use Logistics\Network\Application\Query\FindLeg\FindLegHandler;
use Logistics\Network\Application\Query\FindLeg\FindLegQuery;
use Logistics\Network\Application\Query\FindNode\FindNodeHandler;
use Logistics\Network\Application\Query\FindNode\FindNodeQuery;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraph;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraphHandler;
use Logistics\Network\Application\Query\ListCarrierHandoffHubs\ListCarrierHandoffHubs;
use Logistics\Network\Application\Query\ListCarrierHandoffHubs\ListCarrierHandoffHubsHandler;
use Logistics\Network\Application\Query\ListCities\ListCitiesHandler;
use Logistics\Network\Application\Query\ListCities\ListCitiesQuery;
use Logistics\Network\Application\Query\ListLegs\ListLegsHandler;
use Logistics\Network\Application\Query\ListLegs\ListLegsQuery;
use Logistics\Network\Application\Query\ListNodes\ListNodesHandler;
use Logistics\Network\Application\Query\ListNodes\ListNodesQuery;
use Logistics\Network\Application\Query\ListReceivingDocks\ListReceivingDocksHandler;
use Logistics\Network\Application\Query\ListReceivingDocks\ListReceivingDocksQuery;
use Logistics\Network\Application\Query\OperationalCorridorsByDepartment\OperationalCorridorsByDepartmentHandler;
use Logistics\Network\Application\Query\OperationalCorridorsByDepartment\OperationalCorridorsByDepartmentQuery;
use Logistics\Network\Application\Service\RoutedItineraryPlanner;
use Logistics\Network\Domain\Contract\LegRepository;
use Logistics\Network\Domain\Contract\NodeRepository;
use Logistics\Network\Domain\Contract\ReceivingDockRepository;
use Logistics\Network\Infrastructure\Cache\CachingLegRepository;
use Logistics\Network\Infrastructure\Cache\CachingNodeRepository;
use Logistics\Network\Infrastructure\Persistence\Eloquent\EloquentLegRepository;
use Logistics\Network\Infrastructure\Persistence\Eloquent\EloquentNodeRepository;
use Logistics\Network\Infrastructure\Persistence\Eloquent\EloquentReceivingDockRepository;
use Logistics\Network\Infrastructure\ReadModel\DbCarrierHandoffHubReader;
use Logistics\Network\Infrastructure\ReadModel\DbCityCatalogReader;
use Logistics\Network\Infrastructure\ReadModel\DbNetworkGraphReader;
use Logistics\Network\Infrastructure\ReadModel\DbNetworkNodeDirectory;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Red logística: nodos y tramos.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class NetworkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Nodos y tramos son datos de referencia muy leídos (listados y cálculo de corredores por
        // departamento que consultan promise/planning): se envuelve el repositorio Eloquent con el
        // decorador de cache (Valkey), que cachea all() en forma primitiva (regla #7) y lo invalida al
        // guardar/remover. Las lecturas puntuales y las escrituras siguen yendo a la base.
        $this->app->bind(NodeRepository::class, function ($app): NodeRepository {
            return new CachingNodeRepository(
                $app->make(EloquentNodeRepository::class),
                $app->make(CacheRepository::class),
            );
        });
        $this->app->bind(LegRepository::class, function ($app): LegRepository {
            return new CachingLegRepository(
                $app->make(EloquentLegRepository::class),
                $app->make(CacheRepository::class),
            );
        });
        $this->app->bind(ReceivingDockRepository::class, EloquentReceivingDockRepository::class);

        // Catálogo de ciudades (departamentos + almacén central): lectura directa por query builder.
        $this->app->bind(CityCatalogReader::class, DbCityCatalogReader::class);

        // Hubs de transferencia (handoff a la transportadora) para un envío: lectura directa por query builder.
        $this->app->bind(CarrierHandoffHubReader::class, DbCarrierHandoffHubReader::class);

        // Ruteo de tramos (insumo de planning): directorio de nodos sobre network_nodes y el planificador
        // que aplica el modelo Dismac (propia/interdepartamental/tercerizado).
        $this->app->bind(NetworkNodeDirectory::class, DbNetworkNodeDirectory::class);
        $this->app->bind(ItineraryPlanner::class, RoutedItineraryPlanner::class);

        // Grafo de la red (NET-001): lectura directa por query builder (nodos + tramos + volumen/SLA de los
        // tramos de envío) para el visor force-directed del admin y el embed público.
        $this->app->bind(NetworkGraphReader::class, DbNetworkGraphReader::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        // Los handlers se registran contra el HandlerRegistry singleton del núcleo compartido.
        // El bus los resuelve del contenedor, así reciben sus dependencias inyectadas.
        $registry = $this->app->make(HandlerRegistry::class);
        $registry->register(RegisterNodeCommand::class, RegisterNodeHandler::class);
        $registry->register(DeactivateNodeCommand::class, DeactivateNodeHandler::class);
        $registry->register(ListNodesQuery::class, ListNodesHandler::class);
        $registry->register(FindNodeQuery::class, FindNodeHandler::class);

        // Grafo de la red completo (nodos + aristas con volumen y SLA).
        $registry->register(GetNetworkGraph::class, GetNetworkGraphHandler::class);

        // Tramos/corredores entre nodos.
        $registry->register(DefineLegCommand::class, DefineLegHandler::class);
        $registry->register(RemoveLegCommand::class, RemoveLegHandler::class);
        $registry->register(ListLegsQuery::class, ListLegsHandler::class);
        $registry->register(FindLegQuery::class, FindLegHandler::class);

        // Corredores operativos por departamento: insumo de planning/promise.
        $registry->register(
            OperationalCorridorsByDepartmentQuery::class,
            OperationalCorridorsByDepartmentHandler::class,
        );

        // Andenes de recepción de almacenes centrales (marketplace/inbound).
        $registry->register(RegisterReceivingDockCommand::class, RegisterReceivingDockHandler::class);
        $registry->register(ListReceivingDocksQuery::class, ListReceivingDocksHandler::class);

        // Catálogo de ciudades para la app (elegir la ciudad de una persona, saber cuáles tienen almacén central).
        $registry->register(ListCitiesQuery::class, ListCitiesHandler::class);

        // Hubs de transferencia válidos para el handoff de un envío (SELECT de la app en vez de tipear el nodo).
        $registry->register(ListCarrierHandoffHubs::class, ListCarrierHandoffHubsHandler::class);
    }
}
