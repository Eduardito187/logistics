<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ClosePurchaseOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Cierra una orden de compra y publica el hecho al outbox.
 *
 * @implements CommandHandler<ClosePurchaseOrder>
 */
final readonly class ClosePurchaseOrderHandler implements CommandHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ClosePurchaseOrder);

        $order = $this->orders->findById(PurchaseOrderId::fromString($command->purchaseOrderId));
        if ($order === null) {
            throw ProcurementException::because('La orden de compra no existe.');
        }

        $order->close();

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'procurement.purchase_order');
    }
}
