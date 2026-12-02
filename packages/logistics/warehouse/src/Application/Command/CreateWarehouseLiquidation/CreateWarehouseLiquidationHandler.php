<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\ValuedReentryRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;

/**
 * Abre una liquidación de bodega: reúne los reingresos valorizados pendientes del nodo y período, deja que
 * el agregado los CONSUMA (sume su valor y los marque liquidados), persiste todo y publica los eventos al
 * outbox (la liquidación y cada reingreso consumido, para que aguas abajo se enteren).
 *
 * Dependencias REQUERIDAS (nada nullable en el contenedor).
 *
 * @implements CommandHandler<CreateWarehouseLiquidation>
 */
final readonly class CreateWarehouseLiquidationHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLiquidationRepository $liquidations,
        private ValuedReentryRepository $reentries,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CreateWarehouseLiquidation);

        $reference = trim($command->reference);
        if ($this->liquidations->referenceExists($command->nodeId, $reference)) {
            throw WarehouseException::because("Ya existe una liquidación con la referencia '{$reference}' en ese nodo.");
        }

        $pending = $this->reentries->findPendingByNodeAndPeriod(
            $command->nodeId,
            $command->periodStart,
            $command->periodEnd,
        );

        $id = $this->liquidations->nextIdentity();
        $liquidation = WarehouseLiquidation::consume(
            $id,
            $command->nodeId,
            $reference,
            $command->periodStart,
            $command->periodEnd,
            $pending,
            $this->clock->now(),
        );

        $this->liquidations->save($liquidation);

        // Persistir cada reingreso consumido y publicar su evento de "liquidado" (el agregado los mutó).
        foreach ($pending as $reentry) {
            $this->reentries->save($reentry);
            $this->recordEvents->record($reentry->releaseEvents(), 'warehouse.valued_reentry');
        }

        $this->recordEvents->record($liquidation->releaseEvents(), 'warehouse.liquidation');
    }
}
