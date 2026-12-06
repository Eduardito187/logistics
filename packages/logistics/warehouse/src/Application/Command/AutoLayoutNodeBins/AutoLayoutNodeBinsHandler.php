<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\AutoLayoutNodeBins;

use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Service\WarehouseGridPlanner;
use Logistics\Warehouse\Domain\ValueObject\BinCapacity;
use Logistics\Warehouse\Domain\ValueObject\GridArrangement;

/**
 * Coloca en grilla automática los bins SIN coordenadas de un nodo (OLA VI, F11.1): carga la envolvente del
 * nodo (exige que esté definida), lee los ids de los bins no colocados (lectura acotada, sin cargar
 * agregados), delega el cálculo de posiciones al servicio de dominio WarehouseGridPlanner (PHP puro) y
 * persiste TODAS las coordenadas en una ÚNICA transacción batcheada (sin un UPDATE por bin ni N+1).
 *
 * No emite eventos de dominio: es configuración espacial del gemelo 3D, no un hecho de inventario (igual
 * que SetNodeLayout). Idempotente: si no quedan bins sin colocar, no hace nada.
 *
 * @implements CommandHandler<AutoLayoutNodeBins>
 */
final readonly class AutoLayoutNodeBinsHandler implements CommandHandler
{
    public function __construct(
        private NodeLayoutRepository $layouts,
        private WarehouseLocationRepository $locations,
        private WarehouseGridPlanner $planner,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof AutoLayoutNodeBins);

        $envelope = $this->layouts->findByNode($command->nodeId);
        if ($envelope === null) {
            throw WarehouseException::because(
                "Define primero la envolvente del nodo {$command->nodeId} antes de autogenerar la grilla.",
            );
        }

        $binIds = $this->locations->unplacedBinIds($command->nodeId);
        if ($binIds === []) {
            return;
        }

        $placements = $this->planner->plan(
            $envelope,
            $binIds,
            GridArrangement::of(
                $command->binWidth,
                $command->binDepth,
                $command->binHeight,
                $command->gap,
                $command->aisle,
                $command->margin,
                new BinCapacity($command->maxWeightKg, $command->maxVolumeM3),
            ),
        );

        $this->locations->saveGeometries($placements);
    }
}
