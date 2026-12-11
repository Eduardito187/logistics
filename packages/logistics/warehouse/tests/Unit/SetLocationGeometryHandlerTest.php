<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\SetLocationGeometry\SetLocationGeometry;
use Logistics\Warehouse\Application\Command\SetLocationGeometry\SetLocationGeometryHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseHandlerClock() y warehouseHandlerOutbox() viven en CreateLocationHandlerTest (mismo proceso Pest).

const GEOMETRY_LOC = '0190a0b0-0000-7000-8000-0000000000c1';

/**
 * Repo en memoria que opcionalmente ya tiene una ubicación (para cargarla y asignarle geometría).
 *
 * @return WarehouseLocationRepository&object{saves: int, stored: ?WarehouseLocation}
 */
function geometryLocationRepo(?WarehouseLocation $existing): WarehouseLocationRepository
{
    return new class($existing) implements WarehouseLocationRepository
    {
        public int $saves = 0;

        public function __construct(public ?WarehouseLocation $stored) {}

        public function nextIdentity(): WarehouseLocationId
        {
            return WarehouseLocationId::generate();
        }

        public function save(WarehouseLocation $location): void
        {
            $this->stored = $location;
            $this->saves++;
        }

        public function findById(WarehouseLocationId $id): ?WarehouseLocation
        {
            return $this->stored;
        }

        public function codeExists(string $nodeId, string $code): bool
        {
            return false;
        }

        public function idsByCode(string $nodeId, array $codes): array
        {
            return [];
        }

        public function unplacedBinIds(string $nodeId): array
        {
            return [];
        }

        public function saveGeometries(array $placements): void
        {
            // Doble de test: este caso no ejercita el guardado por lotes de geometrías.
        }
    };
}

function geometryLocation(): WarehouseLocation
{
    $location = WarehouseLocation::create(
        WarehouseLocationId::fromString(GEOMETRY_LOC),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'A-01-01-A',
        LocationPath::of('A', '01', '01', 'A'),
    );
    $location->releaseEvents(); // descartar LocationCreated: la prueba mira solo la asignación de geometría.

    return $location;
}

it('asigna geometría a la ubicación, la guarda y publica el evento', function (): void {
    $repo = geometryLocationRepo(geometryLocation());
    $outbox = warehouseHandlerOutbox();
    $handler = new SetLocationGeometryHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new SetLocationGeometry(GEOMETRY_LOC, 1.0, 2.0, 0.0, 0.8, 1.2, 0.6, 50.0, 0.4));

    expect($repo->saves)->toBe(1)
        ->and($repo->stored?->geometry())->not->toBeNull()
        ->and($repo->stored?->geometry()?->x)->toBe(1.0)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_geometry_assigned');
});

it('rechaza asignar geometría a una ubicación inexistente', function (): void {
    $repo = geometryLocationRepo(null);
    $handler = new SetLocationGeometryHandler($repo, new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()));

    expect(fn () => $handler->handle(new SetLocationGeometry(GEOMETRY_LOC, 1.0, 1.0, 1.0, 1.0, 1.0, 1.0)))
        ->toThrow(WarehouseException::class);
});

it('rechaza una geometría inválida (tamaño no positivo)', function (): void {
    $repo = geometryLocationRepo(geometryLocation());
    $handler = new SetLocationGeometryHandler($repo, new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()));

    expect(fn () => $handler->handle(new SetLocationGeometry(GEOMETRY_LOC, 1.0, 1.0, 1.0, 0.0, 1.0, 1.0)))
        ->toThrow(WarehouseException::class);
});
