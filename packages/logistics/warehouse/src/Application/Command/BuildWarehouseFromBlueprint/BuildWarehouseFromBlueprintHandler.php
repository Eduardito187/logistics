<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\BuildWarehouseFromBlueprint;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\Service\WarehouseBlueprintPlanner;
use Logistics\Warehouse\Domain\ValueObject\BinCapacity;
use Logistics\Warehouse\Domain\ValueObject\GridPlacement;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Domain\ValueObject\PlannedBin;

/**
 * Construye el almacén a partir del plano del diseñador visual (vista de planta): fija la envolvente del nodo
 * y materializa las ubicaciones reales de cada celda de rack (una por nivel).
 *
 * Flujo: (1) el planificador de dominio traduce el plano a bins {código, ruta, geometría}; (2) se fija la
 * envolvente (ancho = cols·cellSize, fondo = rows·cellSize, alto = niveles·altura + holgura); (3) se resuelven
 * en bloque los códigos ya existentes del nodo; (4) se dan de alta SOLO las ubicaciones faltantes (publicando
 * sus eventos al outbox, como CreateLocation); (5) se persiste la geometría de TODAS en una ÚNICA transacción
 * batcheada. Aditivo e idempotente: reconstruir el mismo plano no duplica ni borra nada.
 *
 * @implements CommandHandler<BuildWarehouseFromBlueprint>
 */
final readonly class BuildWarehouseFromBlueprintHandler implements CommandHandler
{
    /** Holgura vertical (m) entre el nivel más alto y el techo de la envolvente. */
    private const HEIGHT_CLEARANCE = 0.5;

    public function __construct(
        private WarehouseLocationRepository $locations,
        private NodeLayoutRepository $layouts,
        private WarehouseBlueprintPlanner $planner,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof BuildWarehouseFromBlueprint);

        $planned = $this->planner->plan(
            $command->zone,
            $command->cols,
            $command->rows,
            $command->cellSize,
            $command->levels,
            $command->levelHeight,
            $command->rackCells,
            new BinCapacity($command->maxWeightKg, $command->maxVolumeM3),
        );

        // Envolvente: la grilla completa en metros + holgura sobre el nivel más alto. El punto de salida (si
        // vino) se centra en su celda; es ambas-o-ninguna (lo garantiza el VO NodeLayout).
        $width = $command->cols * $command->cellSize;
        $depth = $command->rows * $command->cellSize;
        $height = $command->levels * $command->levelHeight + self::HEIGHT_CLEARANCE;
        $exitX = $command->exitCol !== null ? ($command->exitCol + 0.5) * $command->cellSize : null;
        $exitY = $command->exitRow !== null ? ($command->exitRow + 0.5) * $command->cellSize : null;

        $this->layouts->save(NodeLayout::of($command->nodeId, $width, $depth, $height, $exitX, $exitY));

        // Códigos ya existentes del nodo (resolución en bloque, sin N+1): las nuevas se crean, las existentes
        // se reubican.
        $codes = array_map(static fn (PlannedBin $bin): string => $bin->code, $planned);
        $idByCode = $this->locations->idsByCode($command->nodeId, $codes);

        $placements = [];
        foreach ($planned as $bin) {
            $locationId = $idByCode[$bin->code] ?? null;
            if ($locationId === null) {
                $location = WarehouseLocation::create(
                    $this->locations->nextIdentity(),
                    $command->nodeId,
                    $bin->code,
                    $bin->path,
                );
                $this->locations->save($location);
                $this->recordEvents->record($location->releaseEvents(), 'warehouse.location');
                $locationId = $location->id()->toString();
            }
            $placements[] = new GridPlacement($locationId, $bin->geometry);
        }

        $this->locations->saveGeometries($placements);
    }
}
