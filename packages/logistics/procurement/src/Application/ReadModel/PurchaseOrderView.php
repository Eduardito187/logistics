<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\ReadModel;

use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Procurement\Domain\ValueObject\PoLine;

/**
 * Proyección de lectura de una orden de compra para listados y API. Primitivos: no expone objetos de
 * dominio. Cada línea agrega el pendiente (`outstanding` = quantity - received_quantity).
 *
 * El número humano (`PO-000123`) es lo que se muestra; el UUID (`id`) es técnico y no se expone en la UI.
 */
final readonly class PurchaseOrderView
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int, outstanding: int}> $lines
     */
    private function __construct(
        public string $id,
        public string $number,
        public string $supplierId,
        public string $currency,
        public string $incoterm,
        public string $status,
        public array $lines,
    ) {}

    public static function fromDomain(PurchaseOrder $order): self
    {
        $lines = array_map(
            static fn (PoLine $line): array => $line->toArray() + ['outstanding' => $line->outstanding()],
            $order->lines(),
        );

        return new self(
            $order->id()->toString(),
            $order->number(),
            $order->supplierId()->toString(),
            $order->currency(),
            $order->incoterm(),
            $order->status()->value,
            array_values($lines),
        );
    }

    /**
     * @return array{id: string, number: string, supplier_id: string, currency: string, incoterm: string, status: string, lines: list<array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int, outstanding: int}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'supplier_id' => $this->supplierId,
            'currency' => $this->currency,
            'incoterm' => $this->incoterm,
            'status' => $this->status,
            'lines' => $this->lines,
        ];
    }
}
