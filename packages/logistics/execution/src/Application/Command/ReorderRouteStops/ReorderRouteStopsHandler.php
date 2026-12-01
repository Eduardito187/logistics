<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\ReorderRouteStops;

use DateTimeImmutable;
use Logistics\Execution\Domain\Contract\VehicleRouteRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * @implements CommandHandler<ReorderRouteStops>
 */
final readonly class ReorderRouteStopsHandler implements CommandHandler
{
    public function __construct(
        private VehicleRouteRepository $routes,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof ReorderRouteStops) {
            throw ExecutionException::because('ReorderRouteStopsHandler solo maneja ReorderRouteStops');
        }

        $route = $this->routes->findOpenByVehicleId($command->vehicleId);
        if ($route === null) {
            throw ExecutionException::because("el vehículo {$command->vehicleId} no tiene ruta abierta");
        }

        $route->reorderPendingStops($command->shipmentIdsInOrder, new DateTimeImmutable($command->occurredAt));

        $this->routes->save($route);
        $this->recordEvents->record($route->releaseEvents(), 'execution.route');
    }
}
