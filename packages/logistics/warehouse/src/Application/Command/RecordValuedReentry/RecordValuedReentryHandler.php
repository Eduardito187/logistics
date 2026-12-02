<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\RecordValuedReentry;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\ValuationFactorCatalog;
use Logistics\Warehouse\Domain\Contract\ValuedReentryRepository;
use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\Money;

/**
 * Registra un reingreso valorizado: resuelve el factor de la condición en el catálogo configurable, deriva
 * el valor ajustado (`base × factor`), persiste el reingreso y publica el evento al outbox.
 *
 * IDEMPOTENTE: si ya hay un reingreso para el mismo origen y SKU, no hace nada (el reactor puede reentregar
 * el evento de servicio at-least-once). Dependencias REQUERIDAS (nada nullable en el contenedor).
 *
 * @implements CommandHandler<RecordValuedReentry>
 */
final readonly class RecordValuedReentryHandler implements CommandHandler
{
    public function __construct(
        private ValuedReentryRepository $reentries,
        private ValuationFactorCatalog $factors,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RecordValuedReentry);

        $sku = trim($command->sku);

        // Idempotencia: el mismo origen+SKU no genera dos reingresos (reentrega at-least-once del outbox).
        if ($this->reentries->existsForSource($command->sourceType, $command->sourceReference, $sku)) {
            return;
        }

        $factor = $this->factors->factorFor($command->conditionCode);
        $valuation = AssetValuation::of(
            $command->conditionCode,
            $factor,
            Money::of($command->baseValueCents, $command->currency),
        );

        $reentry = ValuedReentry::record(
            $this->reentries->nextIdentity(),
            $command->nodeId,
            $sku,
            $command->quantity,
            $valuation,
            $command->sourceType,
            $command->sourceReference,
            $this->clock->now(),
        );

        $this->reentries->save($reentry);
        $this->recordEvents->record($reentry->releaseEvents(), 'warehouse.valued_reentry');
    }
}
