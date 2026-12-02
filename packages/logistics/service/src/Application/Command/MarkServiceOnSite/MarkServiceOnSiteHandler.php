<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\MarkServiceOnSite;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Marca la orden como en sitio (scheduled/rescheduled → on_site) y publica el evento al outbox.
 *
 * @implements CommandHandler<MarkServiceOnSite>
 */
final readonly class MarkServiceOnSiteHandler implements CommandHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof MarkServiceOnSite);

        $order = $this->orders->findById(ServiceOrderId::fromString($command->serviceOrderId))
            ?? throw ServiceException::because("No existe la orden de servicio {$command->serviceOrderId}.");

        $order->markOnSite();

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'service.service_order');
    }
}
