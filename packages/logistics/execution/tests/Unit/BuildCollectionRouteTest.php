<?php

declare(strict_types=1);

use Logistics\Execution\Application\Command\BuildCollectionRoute\BuildCollectionRoute;
use Logistics\Execution\Application\Command\BuildCollectionRoute\BuildCollectionRouteHandler;
use Logistics\Execution\Domain\Contract\VehicleRouteRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\RouteStop;
use Logistics\Execution\Domain\Model\VehicleRoute;
use Logistics\Execution\Domain\ValueObject\RouteDate;
use Logistics\Execution\Domain\ValueObject\RouteId;
use Logistics\Execution\Domain\ValueObject\RouteStopId;
use Logistics\Execution\Domain\ValueObject\StopType;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Clock\Clock;

// Ruta de RECOJO (casuística 6): una parada `pickup` por comercio + una `delivery` final de consolidación.

const BCR_VEH = 'b2222222-2222-7222-8222-222222222222';
const BCR_NODE_A = 'c3333333-3333-7333-8333-333333333333';
const BCR_NODE_B = 'd4444444-4444-7444-8444-444444444444';
const BCR_CONSOLIDATION = 'e5555555-5555-7555-8555-555555555555';

/**
 * Repositorio en memoria que captura la ruta guardada.
 */
function bcrRepo(?VehicleRoute $existing = null): VehicleRouteRepository
{
    return new class($existing) implements VehicleRouteRepository
    {
        public ?VehicleRoute $saved = null;

        public int $saves = 0;

        public function __construct(private ?VehicleRoute $existing) {}

        public function nextIdentity(): RouteId
        {
            return RouteId::generate();
        }

        public function save(VehicleRoute $route): void
        {
            $this->saved = $route;
            $this->saves++;
        }

        public function findById(RouteId $id): ?VehicleRoute
        {
            return $this->saved;
        }

        public function findByVehicleAndDate(string $vehicleId, RouteDate $date): ?VehicleRoute
        {
            return $this->existing;
        }

        public function findOpenByVehicleId(string $vehicleId): ?VehicleRoute
        {
            return $this->existing;
        }

        public function findByShipmentId(string $shipmentId): ?VehicleRoute
        {
            return null;
        }
    };
}

function bcrRecordEvents(): RecordDomainEvents
{
    $outbox = new class implements OutboxStore
    {
        public function append(OutboxMessage $message): void {}

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };

    $clock = new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-04T08:00:00+00:00');
        }
    };

    return new RecordDomainEvents($outbox, $clock);
}

it('arma N paradas de recojo más una parada final de consolidación', function (): void {
    $repo = bcrRepo();
    $handler = new BuildCollectionRouteHandler($repo, bcrRecordEvents());

    $handler->handle(new BuildCollectionRoute(
        vehicleId: BCR_VEH,
        date: '2026-12-04',
        pickups: [
            ['node_id' => BCR_NODE_A, 'lat' => -16.5, 'lng' => -68.1, 'address' => 'Comercio A'],
            ['node_id' => BCR_NODE_B, 'lat' => -16.6, 'lng' => -68.2, 'address' => 'Comercio B'],
        ],
        consolidationNodeId: BCR_CONSOLIDATION,
        consolidationGeo: ['lat' => -16.7, 'lng' => -68.3],
    ));

    $route = $repo->saved;
    expect($repo->saves)->toBe(1)
        ->and($route)->not->toBeNull();

    $stops = $route->stops();
    expect($stops)->toHaveCount(3)
        // Dos recojos en orden.
        ->and($stops[0]->stopType())->toBe(StopType::Pickup)
        ->and($stops[0]->sequence())->toBe(1)
        ->and($stops[0]->pickupNodeId())->toBe(BCR_NODE_A)
        ->and($stops[0]->consolidationNodeId())->toBe(BCR_CONSOLIDATION)
        ->and($stops[1]->stopType())->toBe(StopType::Pickup)
        ->and($stops[1]->pickupNodeId())->toBe(BCR_NODE_B)
        // Consolidación final como entrega.
        ->and($stops[2]->stopType())->toBe(StopType::Delivery)
        ->and($stops[2]->sequence())->toBe(3)
        ->and($stops[2]->consolidationNodeId())->toBe(BCR_CONSOLIDATION)
        ->and($stops[2]->lat())->toBe(-16.7);
});

it('exige al menos un comercio y el nodo de consolidación', function (): void {
    $handler = new BuildCollectionRouteHandler(bcrRepo(), bcrRecordEvents());

    $handler->handle(new BuildCollectionRoute(BCR_VEH, '2026-12-04', [], BCR_CONSOLIDATION));
})->throws(ExecutionException::class);

it('es idempotente por vehículo+día: con una ruta abierta, falla', function (): void {
    $open = VehicleRoute::assemble(RouteId::generate(), BCR_VEH, RouteDate::fromString('2026-12-04'), [
        RouteStop::plan(
            RouteStopId::generate(),
            'SHIP-OPEN',
            1,
        ),
    ]);
    $open->releaseEvents();

    $handler = new BuildCollectionRouteHandler(bcrRepo($open), bcrRecordEvents());

    $handler->handle(new BuildCollectionRoute(
        BCR_VEH,
        '2026-12-04',
        [['node_id' => BCR_NODE_A]],
        BCR_CONSOLIDATION,
    ));
})->throws(ExecutionException::class);
