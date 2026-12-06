<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CreateSupplyOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Crea la orden de abastecimiento, generando su id (UUID v7) y su referencia humana correlativa
 * (`REP-000123`, nunca el UUID), y publica el hecho al outbox.
 *
 * @implements CommandHandler<CreateSupplyOrder>
 */
final readonly class CreateSupplyOrderHandler implements CommandHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CreateSupplyOrder);

        $lines = [];
        foreach ($command->lines as $line) {
            $lines[] = SupplyLine::of((string) $line['sku'], (int) $line['quantity']);
        }
        if ($lines === []) {
            throw ReplenishmentException::because('La orden de abastecimiento debe tener al menos una línea.');
        }

        $order = SupplyOrder::create(
            $this->orders->nextIdentity(),
            $this->orders->nextReference(),
            $command->originNodeId,
            $command->destinationNodeId,
            $lines,
        );

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.supply_order');
    }
}
