<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ReceivePurchaseOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Registra una recepción contra la orden de compra y publica el evento PIN al outbox (lo consume
 * inventory para crear stock propio).
 *
 * @implements CommandHandler<ReceivePurchaseOrder>
 */
final readonly class ReceivePurchaseOrderHandler implements CommandHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReceivePurchaseOrder);

        $order = $this->orders->findById(PurchaseOrderId::fromString($command->purchaseOrderId));
        if ($order === null) {
            throw ProcurementException::because('La orden de compra no existe.');
        }

        $order->receive($command->warehouseId, $command->lines);

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'procurement.purchase_order');
    }
}
