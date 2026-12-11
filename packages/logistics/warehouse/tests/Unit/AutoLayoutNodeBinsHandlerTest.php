<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBins;
use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBinsHandler;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\Service\WarehouseGridPlanner;
use Logistics\Warehouse\Domain\ValueObject\GridPlacement;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

const AUTO_NODE = '0190a0b0-0000-7000-8000-00000000ab01';

/**
 * Repositorio de envolvente en memoria: devuelve la envolvente dada (o null si no hay).
 */
function autoLayoutsRepo(?NodeLayout $layout): NodeLayoutRepository
{
    return new class($layout) implements NodeLayoutRepository
    {
        public function __construct(private ?NodeLayout $layout) {}

        public function save(NodeLayout $layout): void
        {
            $this->layout = $layout;
        }

        public function findByNode(string $nodeId): ?NodeLayout
        {
            return $this->layout;
        }
    };
}

/**
 * Repositorio de ubicaciones en memoria que expone ids sin colocar y CAPTURA el batch de geometrías.
 *
 * @param  list<string>                                                                 $unplaced
 * @return WarehouseLocationRepository&object{saved: list<GridPlacement>, batches: int}
 */
function autoLocationsRepo(array $unplaced): WarehouseLocationRepository
{
    return new class($unplaced) implements WarehouseLocationRepository
    {
        /** @var list<GridPlacement> */
        public array $saved = [];

        public int $batches = 0;

        /** @param list<string> $unplaced */
        public function __construct(private array $unplaced) {}

        public function nextIdentity(): WarehouseLocationId
        {
            return WarehouseLocationId::generate();
        }

        public function save(WarehouseLocation $location): void
        {
            // Doble de test: este caso no ejercita el guardado de una ubicación individual.
        }

        public function findById(WarehouseLocationId $id): ?WarehouseLocation
        {
            return null;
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
            return $this->unplaced;
        }

        public function saveGeometries(array $placements): void
        {
            $this->saved = $placements;
            $this->batches++;
        }
    };
}

it('autogenera la grilla: lee los bins sin colocar y persiste todo en un solo batch', function (): void {
    $layouts = autoLayoutsRepo(NodeLayout::of(AUTO_NODE, 20.0, 20.0, 6.0));
    $locations = autoLocationsRepo(['a', 'b', 'c']);
    $handler = new AutoLayoutNodeBinsHandler($layouts, $locations, new WarehouseGridPlanner);

    $handler->handle(new AutoLayoutNodeBins(AUTO_NODE, 1.0, 1.0, 1.5));

    expect($locations->batches)->toBe(1) // un ÚNICO batch (sin un UPDATE por bin)
        ->and($locations->saved)->toHaveCount(3)
        ->and($locations->saved[0]->locationId)->toBe('a')
        ->and($locations->saved[0]->geometry->w)->toBe(1.0);
});

it('no hace nada si no quedan bins sin coordenadas', function (): void {
    $layouts = autoLayoutsRepo(NodeLayout::of(AUTO_NODE, 20.0, 20.0, 6.0));
    $locations = autoLocationsRepo([]);
    $handler = new AutoLayoutNodeBinsHandler($layouts, $locations, new WarehouseGridPlanner);

    $handler->handle(new AutoLayoutNodeBins(AUTO_NODE, 1.0, 1.0, 1.5));

    expect($locations->batches)->toBe(0)
        ->and($locations->saved)->toBe([]);
});

it('rechaza autogenerar si el nodo no tiene envolvente definida', function (): void {
    $layouts = autoLayoutsRepo(null);
    $locations = autoLocationsRepo(['a']);
    $handler = new AutoLayoutNodeBinsHandler($layouts, $locations, new WarehouseGridPlanner);

    expect(fn () => $handler->handle(new AutoLayoutNodeBins(AUTO_NODE, 1.0, 1.0, 1.5)))
        ->toThrow(WarehouseException::class);

    expect($locations->batches)->toBe(0);
});

it('propaga el fallo del planner cuando los bins no caben (sin persistir)', function (): void {
    // Envolvente diminuta: capacidad 1, pero hay 2 bins → el planner lanza y no se guarda nada.
    $layouts = autoLayoutsRepo(NodeLayout::of(AUTO_NODE, 2.0, 2.0, 1.0));
    $locations = autoLocationsRepo(['a', 'b']);
    $handler = new AutoLayoutNodeBinsHandler($layouts, $locations, new WarehouseGridPlanner);

    expect(fn () => $handler->handle(new AutoLayoutNodeBins(AUTO_NODE, 1.0, 1.0, 1.0, gap: 0.5, aisle: 5.0, margin: 0.5)))
        ->toThrow(WarehouseException::class);

    expect($locations->batches)->toBe(0);
});
