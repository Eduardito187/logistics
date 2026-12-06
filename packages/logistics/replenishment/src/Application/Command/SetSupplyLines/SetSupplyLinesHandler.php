<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\SetSupplyLines;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Reemplaza las líneas de una orden de abastecimiento en borrador.
 *
 * @implements CommandHandler<SetSupplyLines>
 */
final readonly class SetSupplyLinesHandler implements CommandHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetSupplyLines);

        $order = $this->orders->findById(SupplyOrderId::fromString($command->supplyOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de abastecimiento no existe.');
        }

        $lines = [];
        foreach ($command->lines as $line) {
            $lines[] = SupplyLine::of((string) $line['sku'], (int) $line['quantity']);
        }

        $order->setLines($lines);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.supply_order');
    }
}
