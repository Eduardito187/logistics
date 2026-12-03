<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\SetPurchaseOrderLines;

use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\PoLine;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Reemplaza las líneas de una orden de compra en borrador (no emite evento: cambio de borrador).
 *
 * @implements CommandHandler<SetPurchaseOrderLines>
 */
final readonly class SetPurchaseOrderLinesHandler implements CommandHandler
{
    public function __construct(
        private PurchaseOrderRepository $orders,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetPurchaseOrderLines);

        $order = $this->orders->findById(PurchaseOrderId::fromString($command->purchaseOrderId));
        if ($order === null) {
            throw ProcurementException::because('La orden de compra no existe.');
        }

        $lines = [];
        foreach ($command->lines as $line) {
            $lines[] = PoLine::of(
                (string) $line['sku'],
                (int) $line['quantity'],
                (int) $line['unit_cost_cents'],
            );
        }

        $order->setLines($lines);

        $this->orders->save($order);
    }
}
