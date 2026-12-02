<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;

/**
 * Confirma una liquidación de bodega (cierre contable) y publica el evento al outbox. Dependencias
 * REQUERIDAS (nada nullable en el contenedor).
 *
 * @implements CommandHandler<ConfirmWarehouseLiquidation>
 */
final readonly class ConfirmWarehouseLiquidationHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLiquidationRepository $liquidations,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ConfirmWarehouseLiquidation);

        $liquidation = $this->liquidations->findById(WarehouseLiquidationId::fromString($command->liquidationId))
            ?? throw WarehouseException::because("No existe la liquidación {$command->liquidationId}.");

        $liquidation->confirm($this->clock->now());

        $this->liquidations->save($liquidation);
        $this->recordEvents->record($liquidation->releaseEvents(), 'warehouse.liquidation');
    }
}
