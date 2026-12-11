<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Command\CreateLocation\CreateLocation;
use Logistics\Warehouse\Application\Command\CreateLocation\CreateLocationHandler;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\BinCapacityReader;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\Service\BinCapacityGuard;
use Logistics\Warehouse\Domain\ValueObject\BinLoad;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Verificador de capacidad de bin para los tests de los handlers de alta de stock. Por defecto el bin NO
 * declara capacidad (BinLoad sin máximos) → la invariante nunca bloquea; quien quiera probar el sobre-llenado
 * (W-005) pasa su propio reader/perfil.
 */
function warehouseCapacityChecker(?BinCapacityReader $reader = null, ?SkuProfileProvider $profiles = null): BinCapacityChecker
{
    $reader ??= new class implements BinCapacityReader
    {
        public function loadFor(string $locationId): BinLoad
        {
            return new BinLoad(null, null, 0.0, 0.0);
        }
    };

    $profiles ??= new class implements SkuProfileProvider
    {
        public function profileFor(string $sku, ?string $nodeId = null): SkuProfile
        {
            return SkuProfile::normal();
        }
    };

    return new BinCapacityChecker($reader, $profiles, new BinCapacityGuard);
}

function warehouseHandlerClock(): Clock
{
    return new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-01T12:00:00+00:00');
        }
    };
}

/**
 * @return OutboxStore&object{messages: list<OutboxMessage>}
 */
function warehouseHandlerOutbox(): OutboxStore
{
    return new class implements OutboxStore
    {
        /** @var list<OutboxMessage> */
        public array $messages = [];

        public function append(OutboxMessage $message): void
        {
            $this->messages[] = $message;
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };
}

/**
 * Repo en memoria del maestro de ubicaciones.
 */
function warehouseLocationRepo(bool $codeTaken = false): WarehouseLocationRepository
{
    return new class($codeTaken) implements WarehouseLocationRepository
    {
        public int $saves = 0;

        /** @var array<string, WarehouseLocation> */
        public array $stored = [];

        public function __construct(private bool $codeTaken) {}

        public function nextIdentity(): WarehouseLocationId
        {
            return WarehouseLocationId::generate();
        }

        public function save(WarehouseLocation $location): void
        {
            $this->stored[$location->id()->toString()] = $location;
            $this->saves++;
        }

        public function findById(WarehouseLocationId $id): ?WarehouseLocation
        {
            return $this->stored[$id->toString()] ?? null;
        }

        public function codeExists(string $nodeId, string $code): bool
        {
            return $this->codeTaken;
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

it('crea una ubicación, la guarda y publica LocationCreated', function (): void {
    $repo = warehouseLocationRepo();
    $outbox = warehouseHandlerOutbox();
    $handler = new CreateLocationHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new CreateLocation(
        nodeId: '0190a0b0-0000-7000-8000-0000000000aa',
        code: 'a-01-03-b',
        zone: 'A',
        aisle: '01',
        rack: '03',
        bin: 'B',
    ));

    expect($repo->saves)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_created');
});

it('rechaza un código ya usado en el nodo', function (): void {
    $repo = warehouseLocationRepo(codeTaken: true);
    $outbox = warehouseHandlerOutbox();
    $handler = new CreateLocationHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    expect(fn () => $handler->handle(new CreateLocation(
        nodeId: '0190a0b0-0000-7000-8000-0000000000aa',
        code: 'A-01-03-B',
        zone: 'A',
    )))->toThrow(WarehouseException::class);

    expect($repo->saves)->toBe(0)
        ->and($outbox->messages)->toBe([]);
});
