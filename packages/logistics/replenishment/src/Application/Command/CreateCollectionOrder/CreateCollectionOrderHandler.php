<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CreateCollectionOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Crea la orden de recojo multi-origen, generando su id (UUID v7) y su referencia humana correlativa
 * (`COL-000123`, nunca el UUID), y publica el hecho al outbox.
 *
 * @implements CommandHandler<CreateCollectionOrder>
 */
final readonly class CreateCollectionOrderHandler implements CommandHandler
{
    public function __construct(
        private CollectionOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CreateCollectionOrder);

        $pickups = [];
        foreach ($command->pickups as $pickup) {
            $pickups[] = PickupPoint::fromArray($pickup);
        }
        if ($pickups === []) {
            throw ReplenishmentException::because('La orden de recojo debe tener al menos un punto de origen.');
        }

        $order = CollectionOrder::create(
            $this->orders->nextIdentity(),
            $this->orders->nextReference(),
            $pickups,
            $command->consolidationNodeId,
        );

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'replenishment.collection_order');
    }
}
