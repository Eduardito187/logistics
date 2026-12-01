<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\ResolveDeliveryFailure;

use DateTimeImmutable;
use Logistics\Execution\Domain\Contract\DeliveryRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\FailureResolution;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Persiste la resolución de una entrega fallida y emite el evento para los contextos downstream.
 *
 * @implements CommandHandler<ResolveDeliveryFailure>
 */
final class ResolveDeliveryFailureHandler implements CommandHandler
{
    public function __construct(
        private readonly DeliveryRepository $deliveries,
        private readonly RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof ResolveDeliveryFailure) {
            throw ExecutionException::because('ResolveDeliveryFailureHandler solo maneja ResolveDeliveryFailure');
        }

        $resolution = FailureResolution::tryFromLoose($command->resolution);
        if ($resolution === null) {
            throw ExecutionException::because("resolución no válida: {$command->resolution}");
        }

        $delivery = $this->deliveries->findByShipmentId($command->shipmentId);
        if ($delivery === null) {
            throw ExecutionException::because("no hay entrega para el envío {$command->shipmentId}");
        }

        $delivery->resolveFailure(
            $resolution,
            $command->targetDate,
            $command->resolvedBy,
            new DateTimeImmutable,
        );

        $this->deliveries->save($delivery);
        $this->recordEvents->record($delivery->releaseEvents(), 'execution.delivery');
    }
}
