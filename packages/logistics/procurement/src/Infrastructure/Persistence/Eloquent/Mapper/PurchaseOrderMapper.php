<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Procurement\Domain\ValueObject\PoLine;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderStatus;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;

/**
 * Traduce entre el agregado PurchaseOrder (dominio) y su fila Eloquent (cabecera + líneas JSONB).
 */
final class PurchaseOrderMapper
{
    public function toDomain(PurchaseOrderRecord $record): PurchaseOrder
    {
        $lines = [];
        foreach ($record->lines as $line) {
            if (is_array($line)) {
                /** @var array{sku: string, quantity: int, unit_cost_cents: int, received_quantity?: int} $line */
                $lines[] = PoLine::fromArray($line);
            }
        }

        return PurchaseOrder::reconstitute(
            PurchaseOrderId::fromString($record->id),
            SupplierId::fromString($record->supplier_id),
            $record->number,
            $record->currency,
            $record->incoterm,
            PurchaseOrderStatus::fromLoose($record->status),
            $lines,
            (bool) ($record->is_import ?? false),
        );
    }

    /**
     * @return array{id: string, number: string, supplier_id: string, currency: string, incoterm: string, is_import: bool, status: string, lines: list<array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int}>}
     */
    public function toRow(PurchaseOrder $order): array
    {
        return [
            'id' => $order->id()->toString(),
            'number' => $order->number(),
            'supplier_id' => $order->supplierId()->toString(),
            'currency' => $order->currency(),
            'incoterm' => $order->incoterm(),
            'is_import' => $order->isImport(),
            'status' => $order->status()->value,
            'lines' => array_map(static fn (PoLine $line): array => $line->toArray(), $order->lines()),
        ];
    }
}
