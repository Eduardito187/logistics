<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\BuildWarehouseFromBlueprint\BuildWarehouseFromBlueprint;
use Logistics\Warehouse\Application\Command\BuildWarehouseFromBlueprint\BuildWarehouseFromBlueprintHandler;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\Service\WarehouseBlueprintPlanner;
use Logistics\Warehouse\Domain\ValueObject\GridPlacement;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

const BLUEPRINT_NODE = '0190a0b0-0000-7000-8000-00000000bb01';

/**
 * Repositorio de envolvente en memoria que CAPTURA el último layout guardado.
 *
 * @return NodeLayoutRepository&object{saved: ?NodeLayout}
 */
function blueprintLayoutsRepo(): NodeLayoutRepository
{
    return new class implements NodeLayoutRepository
    {
        public ?NodeLayout $saved = null;

        public function save(NodeLayout $layout): void
        {
            $this->saved = $layout;
        }

        public function findByNode(string $nodeId): ?NodeLayout
        {
            return $this->saved;
        }
    };
}

/**
 * Repositorio de ubicaciones en memoria: resuelve códigos ya existentes (mapa dado), cuenta altas y captura
 * el batch de geometrías.
 *
 * @param  array<string, string>                                                                               $existingByCode
 * @return WarehouseLocationRepository&object{created: list<string>, saved: list<GridPlacement>, batches: int}
 */
function blueprintLocationsRepo(array $existingByCode = []): WarehouseLocationRepository
{
    return new class($existingByCode) implements WarehouseLocationRepository
    {
        /** @var list<string> códigos de las ubicaciones dadas de alta */
        public array $created = [];

        /** @var list<GridPlacement> */
        public array $saved = [];

        public int $batches = 0;

        /** @param array<string, string> $existingByCode */
        public function __construct(private array $existingByCode) {}

        public function nextIdentity(): WarehouseLocationId
        {
            return WarehouseLocationId::generate();
        }

        public function save(WarehouseLocation $location): void
        {
            $this->created[] = $location->code();
        }

        public function findById(WarehouseLocationId $id): ?WarehouseLocation
        {
            return null;
        }

        public function codeExists(string $nodeId, string $code): bool
        {
            return isset($this->existingByCode[strtoupper(trim($code))]);
        }

        public function idsByCode(string $nodeId, array $codes): array
        {
            $out = [];
            foreach ($codes as $code) {
                $code = strtoupper(trim($code));
                if (isset($this->existingByCode[$code])) {
                    $out[$code] = $this->existingByCode[$code];
                }
            }

            return $out;
        }

        public function unplacedBinIds(string $nodeId): array
        {
            return [];
        }

        public function saveGeometries(array $placements): void
        {
            $this->saved = $placements;
            $this->batches++;
        }
    };
}

function blueprintHandler(WarehouseLocationRepository $locations, NodeLayoutRepository $layouts): BuildWarehouseFromBlueprintHandler
{
    return new BuildWarehouseFromBlueprintHandler(
        $locations,
        $layouts,
        new WarehouseBlueprintPlanner,
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
    );
}

it('construye el plano: fija la envolvente, crea las ubicaciones y las posiciona en un batch', function (): void {
    $locations = blueprintLocationsRepo();
    $layouts = blueprintLayoutsRepo();
    $handler = blueprintHandler($locations, $layouts);

    // 2 celdas de rack × 2 niveles = 4 ubicaciones. Grilla 3×3 celdas de 1 m.
    $handler->handle(new BuildWarehouseFromBlueprint(
        nodeId: BLUEPRINT_NODE,
        cols: 3,
        rows: 3,
        cellSize: 1.0,
        levels: 2,
        levelHeight: 1.5,
        rackCells: [['col' => 0, 'row' => 0], ['col' => 1, 'row' => 0]],
        exitCol: 1,
        exitRow: 2,
    ));

    expect($locations->created)->toHaveCount(4)        // todas nuevas
        ->and($locations->batches)->toBe(1)             // un ÚNICO batch de geometrías
        ->and($locations->saved)->toHaveCount(4)
        ->and($layouts->saved)->not->toBeNull();

    $env = $layouts->saved;
    expect($env->width)->toBe(3.0)                      // cols × cellSize
        ->and($env->depth)->toBe(3.0)
        ->and($env->height)->toBe(2 * 1.5 + 0.5)        // niveles × altura + holgura
        ->and($env->exitX)->toBe(1.5)                   // (exitCol + 0.5) × cellSize
        ->and($env->exitY)->toBe(2.5);

    // Primer bin: celda (0,0) nivel 1 en el origen, tamaño = celda × celda × altura de nivel.
    expect($locations->saved[0]->geometry->x)->toBe(0.0)
        ->and($locations->saved[0]->geometry->w)->toBe(1.0)
        ->and($locations->saved[0]->geometry->h)->toBe(1.5);
});

it('es idempotente: si los códigos ya existen, no recrea y solo reubica', function (): void {
    // Las 4 ubicaciones del plano ya existen (código → id).
    $existing = [
        'A-01-01-01' => 'id-1',
        'A-01-01-02' => 'id-2',
        'A-02-01-01' => 'id-3',
        'A-02-01-02' => 'id-4',
    ];
    $locations = blueprintLocationsRepo($existing);
    $layouts = blueprintLayoutsRepo();
    $handler = blueprintHandler($locations, $layouts);

    $handler->handle(new BuildWarehouseFromBlueprint(
        nodeId: BLUEPRINT_NODE,
        cols: 3,
        rows: 3,
        cellSize: 1.0,
        levels: 2,
        levelHeight: 1.5,
        rackCells: [['col' => 0, 'row' => 0], ['col' => 1, 'row' => 0]],
    ));

    expect($locations->created)->toBe([])              // no recrea ninguna
        ->and($locations->saved)->toHaveCount(4)        // pero reubica las 4
        ->and($locations->saved[0]->locationId)->toBe('id-1');
});

it('rechaza un plano sin celdas de rack', function (): void {
    $locations = blueprintLocationsRepo();
    $layouts = blueprintLayoutsRepo();
    $handler = blueprintHandler($locations, $layouts);

    expect(fn () => $handler->handle(new BuildWarehouseFromBlueprint(
        nodeId: BLUEPRINT_NODE,
        cols: 3,
        rows: 3,
        cellSize: 1.0,
        levels: 1,
        levelHeight: 1.5,
        rackCells: [],
    )))->toThrow(WarehouseException::class);

    expect($locations->batches)->toBe(0);
});

it('rechaza una celda fuera de la grilla', function (): void {
    $locations = blueprintLocationsRepo();
    $layouts = blueprintLayoutsRepo();
    $handler = blueprintHandler($locations, $layouts);

    expect(fn () => $handler->handle(new BuildWarehouseFromBlueprint(
        nodeId: BLUEPRINT_NODE,
        cols: 2,
        rows: 2,
        cellSize: 1.0,
        levels: 1,
        levelHeight: 1.5,
        rackCells: [['col' => 5, 'row' => 0]], // col 5 no existe en una grilla de 2
    )))->toThrow(WarehouseException::class);
});
