<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Marca recibida en destino una orden de abastecimiento en tránsito y publica el hecho al outbox.
 *
 * @implements CommandHandler<MarkSupplyOrderReceived>
 */
final readonly class MarkSupplyOrderReceivedHandler implements CommandHandler
{
    public function __construct(
        private SupplyOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof MarkSupplyOrderReceived);

        $order = $this->orders->findById(SupplyOrderId::fromString($command->supplyOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de abastecimiento no existe.');
        }

        $order->markReceived();

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.supply_order');
    }
}
