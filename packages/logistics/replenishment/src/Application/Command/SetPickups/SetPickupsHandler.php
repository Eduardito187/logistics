<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\SetPickups;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Reemplaza los puntos de recojo de una orden en borrador.
 *
 * @implements CommandHandler<SetPickups>
 */
final readonly class SetPickupsHandler implements CommandHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetPickups);

        $order = $this->orders->findById(CollectionOrderId::fromString($command->collectionOrderId));
        if ($order === null) {
            throw ReplenishmentException::because('La orden de recojo no existe.');
        }

        $pickups = [];
        foreach ($command->pickups as $pickup) {
            $pickups[] = PickupPoint::fromArray($pickup);
        }

        $order->setPickups($pickups);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.collection_order');
    }
}
