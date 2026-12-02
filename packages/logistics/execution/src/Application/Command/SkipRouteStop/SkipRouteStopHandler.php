<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\SkipRouteStop;

use DateTimeImmutable;
use Logistics\Execution\Domain\Contract\VehicleRouteRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * @implements CommandHandler<SkipRouteStop>
 */
final readonly class SkipRouteStopHandler implements CommandHandler
{
    public function __construct(
        private VehicleRouteRepository $routes,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof SkipRouteStop) {
            throw ExecutionException::because('SkipRouteStopHandler solo maneja SkipRouteStop');
        }

        $route = $this->routes->findByShipmentId($command->shipmentId);
        if ($route === null) {
            throw ExecutionException::because("el envío {$command->shipmentId} no es parada de ninguna ruta");
        }

        $route->skipStop($command->shipmentId, $command->reason, new DateTimeImmutable($command->occurredAt));

        $this->routes->save($route);
        $this->recordEvents->record($route->releaseEvents(), 'execution.route');
    }
}
