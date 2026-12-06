<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\BuildCollectionRoute;

use Logistics\Execution\Domain\Contract\VehicleRouteRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\RouteStop;
use Logistics\Execution\Domain\Model\VehicleRoute;
use Logistics\Execution\Domain\ValueObject\RouteDate;
use Logistics\Execution\Domain\ValueObject\RouteStatus;
use Logistics\Execution\Domain\ValueObject\RouteStopId;
use Logistics\Execution\Domain\ValueObject\StopType;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Arma la ruta de recojo del día de un camión: una parada `pickup` por comercio de origen (en el orden
 * dado) más una parada final de consolidación (`delivery`) en el nodo destino. Persiste la ruta y publica
 * sus eventos al outbox (sin I/O síncrono: el handoff ocurre por los eventos).
 *
 * Idempotente por vehículo + día (igual que AssembleDailyRoute): si ya hay una ruta abierta para ese camión
 * y día, falla; si la del día ya se completó, arma una ruta nueva.
 *
 * El save del repositorio y el append al outbox corren en la misma transacción del decorador transaccional
 * del CommandBus; por eso acá no hay nada del framework. Deja el id en lastRouteId() para el llamador.
 *
 * @implements CommandHandler<BuildCollectionRoute>
 */
final class BuildCollectionRouteHandler implements CommandHandler
{
    private ?string $lastRouteId = null;

    public function __construct(
        private readonly VehicleRouteRepository $routes,
        private readonly RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof BuildCollectionRoute) {
            throw ExecutionException::because('BuildCollectionRouteHandler solo maneja BuildCollectionRoute');
        }

        if ($command->pickups === []) {
            throw ExecutionException::because('la ruta de recojo necesita al menos un comercio de origen');
        }

        $consolidationNodeId = trim($command->consolidationNodeId);
        if ($consolidationNodeId === '') {
            throw ExecutionException::because('la ruta de recojo requiere el nodo de consolidación');
        }

        $date = RouteDate::fromString($command->date);

        // Una sola ruta ABIERTA por camión y día. Si la del día ya se completó, se arma una nueva (otro id).
        $existing = $this->routes->findByVehicleAndDate($command->vehicleId, $date);
        if ($existing !== null && $existing->status() !== RouteStatus::Completed) {
            throw ExecutionException::because("ya existe una ruta abierta para el vehículo {$command->vehicleId} el {$command->date}");
        }

        $stops = $this->buildStops($command, $consolidationNodeId);

        $route = VehicleRoute::assemble(
            $this->routes->nextIdentity(),
            $command->vehicleId,
            $date,
            $stops,
        );

        $this->routes->save($route);
        $this->lastRouteId = $route->id()->toString();

        $this->recordEvents->record($route->releaseEvents(), 'execution.route');
    }

    /**
     * Paradas de la ruta: una `pickup` por comercio (en orden) y una `delivery` final de consolidación. Cada
     * parada de recojo usa una referencia sintética estable (`pickup:{node}`) como shipmentId: no es un envío
     * real, por eso el dedupe de envíos de la ruta no la toca. La consolidación usa `consolidation:{node}`.
     *
     * @return list<RouteStop>
     */
    private function buildStops(BuildCollectionRoute $command, string $consolidationNodeId): array
    {
        $stops = [];
        $sequence = 1;

        foreach ($command->pickups as $pickup) {
            $nodeId = trim((string) ($pickup['node_id'] ?? ''));
            if ($nodeId === '') {
                throw ExecutionException::because('cada parada de recojo requiere el comercio de origen (node_id)');
            }

            $stops[] = RouteStop::plan(
                RouteStopId::generate(),
                'pickup:'.$nodeId,
                $sequence,
                null,
                null,
                self::text($pickup['address'] ?? null),
                null,
                self::coordinate($pickup['lat'] ?? null),
                self::coordinate($pickup['lng'] ?? null),
                null,
                StopType::Pickup,
                $nodeId,
                $consolidationNodeId,
            );
            $sequence++;
        }

        // Parada final de consolidación: tipo `delivery` (dejar todo lo levantado en el nodo destino).
        $geo = $command->consolidationGeo ?? [];
        $stops[] = RouteStop::plan(
            RouteStopId::generate(),
            'consolidation:'.$consolidationNodeId,
            $sequence,
            null,
            null,
            null,
            null,
            self::coordinate($geo['lat'] ?? null),
            self::coordinate($geo['lng'] ?? null),
            null,
            StopType::Delivery,
            null,
            $consolidationNodeId,
        );

        return $stops;
    }

    /**
     * Id de la ruta armada tras el último handle().
     */
    public function lastRouteId(): string
    {
        if ($this->lastRouteId === null) {
            throw ExecutionException::because('todavía no se armó ninguna ruta de recojo en este handler');
        }

        return $this->lastRouteId;
    }

    private static function coordinate(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function text(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
