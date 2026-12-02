<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\CreateServiceOrder;

use DateTimeImmutable;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceType;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Construye la orden de servicio, la persiste y publica sus eventos al outbox (en la transacción del
 * CommandBus).
 *
 * @implements CommandHandler<CreateServiceOrder>
 */
final readonly class CreateServiceOrderHandler implements CommandHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CreateServiceOrder);

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($command->scheduledDate));
        if ($date === false) {
            throw ServiceException::because("Fecha de agenda inválida: {$command->scheduledDate} (se espera Y-m-d).");
        }

        $origin = null;
        if ($command->originReference !== null && trim($command->originReference) !== '') {
            $origin = ServiceOrigin::of(
                ServiceOriginKind::fromLoose($command->originKind ?? ServiceOriginKind::Order->value),
                $command->originReference,
            );
        }

        $order = ServiceOrder::create(
            $this->orders->nextIdentity(),
            $this->orders->nextCode(),
            ServiceType::fromLoose($command->type),
            $command->customerName,
            $command->customerId,
            $command->address,
            $origin,
            ServiceSchedule::of($date, $command->window),
            $command->technicianId,
        );

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'service.service_order');
    }
}
