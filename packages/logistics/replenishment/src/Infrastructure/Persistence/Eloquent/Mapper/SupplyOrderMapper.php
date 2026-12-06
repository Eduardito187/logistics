<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderStatus;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;

/**
 * Traduce entre el agregado SupplyOrder (dominio) y su fila Eloquent (cabecera + líneas JSONB).
 */
final class SupplyOrderMapper
{
    public function toDomain(SupplyOrderRecord $record): SupplyOrder
    {
        $lines = [];
        foreach ($record->lines as $line) {
            if (is_array($line)) {
                /** @var array{sku: string, quantity: int} $line */
                $lines[] = SupplyLine::fromArray($line);
            }
        }

        return SupplyOrder::reconstitute(
            SupplyOrderId::fromString($record->id),
            $record->reference,
            $record->origin_node_id,
            $record->destination_node_id,
            SupplyOrderStatus::fromLoose($record->status),
            $lines,
        );
    }

    /**
     * @return array{id: string, reference: string, origin_node_id: string, destination_node_id: string, status: string, lines: list<array{sku: string, quantity: int}>}
     */
    public function toRow(SupplyOrder $order): array
    {
        return [
            'id' => $order->id()->toString(),
            'reference' => $order->reference(),
            'origin_node_id' => $order->originNodeId(),
            'destination_node_id' => $order->destinationNodeId(),
            'status' => $order->status()->value,
            'lines' => array_values(array_map(static fn (SupplyLine $line): array => $line->toArray(), $order->lines())),
        ];
    }
}
