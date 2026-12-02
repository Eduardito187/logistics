<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\ResolveServiceOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\ValueObject\ChecklistItem;
use Logistics\Service\Domain\ValueObject\ResolvedAsset;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Resuelve la orden con la evidencia capturada (on_site → resolved) y publica el evento al outbox.
 *
 * @implements CommandHandler<ResolveServiceOrder>
 */
final readonly class ResolveServiceOrderHandler implements CommandHandler
{
    public function __construct(
        private ServiceOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ResolveServiceOrder);

        $order = $this->orders->findById(ServiceOrderId::fromString($command->serviceOrderId))
            ?? throw ServiceException::because("No existe la orden de servicio {$command->serviceOrderId}.");

        $checklist = array_map(
            static fn (array $item): ChecklistItem => ChecklistItem::of(
                (string) ($item['label'] ?? ''),
                (bool) ($item['passed'] ?? false),
                isset($item['note']) ? (string) $item['note'] : null,
            ),
            array_values($command->checklist),
        );

        $asset = null;
        if ($command->restockAsset !== null) {
            $data = $command->restockAsset;
            $condition = isset($data['condition']) && is_string($data['condition']) ? $data['condition'] : null;
            $currency = isset($data['currency']) && is_string($data['currency']) && $data['currency'] !== '' ? $data['currency'] : 'BOB';
            $asset = ResolvedAsset::of(
                (string) ($data['sku'] ?? ''),
                (int) ($data['quantity'] ?? 0),
                (int) ($data['base_value_cents'] ?? 0),
                (string) ($data['node_id'] ?? ''),
                $condition,
                $currency,
            );
        }

        $order->resolve(ServiceEvidence::of(array_values($command->photoUrls), $checklist), $asset);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'service.service_order');
    }
}
