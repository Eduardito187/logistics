<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\AssignTechnician;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Asigna el técnico a la orden y publica el evento al outbox.
 *
 * @implements CommandHandler<AssignTechnician>
 */
final readonly class AssignTechnicianHandler implements CommandHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof AssignTechnician);

        $order = $this->orders->findById(ServiceOrderId::fromString($command->serviceOrderId))
            ?? throw ServiceException::because("No existe la orden de servicio {$command->serviceOrderId}.");

        $order->assignTechnician($command->technicianId);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'service.service_order');
    }
}
