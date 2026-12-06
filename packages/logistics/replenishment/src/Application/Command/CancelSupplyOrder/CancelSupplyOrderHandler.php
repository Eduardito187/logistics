<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CancelSupplyOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Anula una orden de abastecimiento y publica el hecho al outbox.
 *
 * @implements CommandHandler<CancelSupplyOrder>
 */
final readonly class CancelSupplyOrderHandler implements CommandHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CancelSupplyOrder);

        $order = $this->orders->findById(SupplyOrderId::fromString($command->supplyOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de abastecimiento no existe.');
        }

        $order->cancel($command->reason);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.supply_order');
    }
}
