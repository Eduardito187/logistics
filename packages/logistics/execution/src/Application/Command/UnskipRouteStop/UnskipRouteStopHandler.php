<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\UnskipRouteStop;

use DateTimeImmutable;
use Logistics\Execution\Domain\Contract\VehicleRouteRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * @implements CommandHandler<UnskipRouteStop>
 */
final readonly class UnskipRouteStopHandler implements CommandHandler
{
    public function __construct(
        private VehicleRouteRepository $routes,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof UnskipRouteStop) {
            throw ExecutionException::because('UnskipRouteStopHandler solo maneja UnskipRouteStop');
        }

        $route = $this->routes->findByShipmentId($command->shipmentId);
        if ($route === null) {
            throw ExecutionException::because("el envío {$command->shipmentId} no es parada de ninguna ruta");
        }

        $route->unskipStop($command->shipmentId, new DateTimeImmutable($command->occurredAt));

        $this->routes->save($route);
        $this->recordEvents->record($route->releaseEvents(), 'execution.route');
    }
}
