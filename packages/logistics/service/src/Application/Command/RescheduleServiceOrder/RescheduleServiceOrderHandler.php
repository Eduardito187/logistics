<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\RescheduleServiceOrder;

use DateTimeImmutable;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Reprograma la orden a una nueva fecha/ventana (→ rescheduled) y publica el evento al outbox.
 *
 * @implements CommandHandler<RescheduleServiceOrder>
 */
final readonly class RescheduleServiceOrderHandler implements CommandHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RescheduleServiceOrder);

        $order = $this->orders->findById(ServiceOrderId::fromString($command->serviceOrderId))
            ?? throw ServiceException::because("No existe la orden de servicio {$command->serviceOrderId}.");

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($command->scheduledDate));
        if ($date === false) {
            throw ServiceException::because("Fecha de agenda inválida: {$command->scheduledDate} (se espera Y-m-d).");
        }

        $order->reschedule(ServiceSchedule::of($date, $command->window), $command->reason);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'service.service_order');
    }
}
