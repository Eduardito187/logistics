<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Completa una orden de recojo despachada y publica el hecho al outbox.
 *
 * @implements CommandHandler<MarkCollectionOrderCompleted>
 */
final readonly class MarkCollectionOrderCompletedHandler implements CommandHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof MarkCollectionOrderCompleted);

        $order = $this->orders->findById(CollectionOrderId::fromString($command->collectionOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de recojo no existe.');
        }

        $order->markCompleted();

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.collection_order');
    }
}
