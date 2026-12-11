<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\CreatePurchaseOrder;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Procurement\Domain\ValueObject\PoLine;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Crea la orden de compra en borrador, generando su id (UUID v7) y su número humano correlativo
 * (`PO-000123`, nunca el UUID), y publica el hecho al outbox.
 *
 * @implements CommandHandler<CreatePurchaseOrder>
 */
final readonly class CreatePurchaseOrderHandler implements CommandHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private SupplierRepository $suppliers,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CreatePurchaseOrder);

        $supplierId = SupplierId::fromString($command->supplierId);
        if ($this->suppliers->findById($supplierId) === null) {
            throw ProcurementException::because('El proveedor no existe.');
        }

        $lines = [];
        foreach ($command->lines as $line) {
            $lines[] = PoLine::of(
                (string) $line['sku'],
                (int) $line['quantity'],
                (int) $line['unit_cost_cents'],
            );
        }
        if ($lines === []) {
            throw ProcurementException::because('La orden de compra debe tener al menos una línea.');
        }

        $order = PurchaseOrder::create(
            $this->orders->nextIdentity(),
            $supplierId,
            $this->orders->nextNumber(),
            $command->currency,
            $command->incoterm,
            $lines,
            $command->isImport,
        );

        $this->orders->save($order);

        $this->recordEvents->record($order->releaseEvents(), 'procurement.purchase_order');
    }
}
