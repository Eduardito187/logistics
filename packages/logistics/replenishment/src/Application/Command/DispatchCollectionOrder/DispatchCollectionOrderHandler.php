<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\DispatchCollectionOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Despacha una orden de recojo y publica el evento PIN (replenishment.collection_order_dispatched) al
 * outbox (lo consume execution para armar la ruta de recojo multi-origen).
 *
 * @implements CommandHandler<DispatchCollectionOrder>
 */
final readonly class DispatchCollectionOrderHandler implements CommandHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof DispatchCollectionOrder);

        $order = $this->orders->findById(CollectionOrderId::fromString($command->collectionOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de recojo no existe.');
        }

        $order->dispatch($command->vehicleId, $command->date);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.collection_order');
    }
}
