<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\ApproveSupplyOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Aprueba una orden de abastecimiento y publica el evento PIN (replenishment.supply_order_approved) al
 * outbox (lo consume shipments para crear el envío Transfer origen→destino).
 *
 * @implements CommandHandler<ApproveSupplyOrder>
 */
final readonly class ApproveSupplyOrderHandler implements CommandHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ApproveSupplyOrder);

        $order = $this->orders->findById(SupplyOrderId::fromString($command->supplyOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de abastecimiento no existe.');
        }

        $order->approve();

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.supply_order');
    }
}
