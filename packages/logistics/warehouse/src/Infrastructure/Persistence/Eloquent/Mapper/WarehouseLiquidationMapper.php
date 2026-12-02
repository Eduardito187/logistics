<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\LiquidationStatus;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLiquidationRecord;

/**
 * Traduce entre el agregado WarehouseLiquidation (dominio) y su fila Eloquent.
 */
final class WarehouseLiquidationMapper
{
    public function toDomain(WarehouseLiquidationRecord $record): WarehouseLiquidation
    {
        return WarehouseLiquidation::reconstitute(
            WarehouseLiquidationId::fromString($record->id),
            $record->node_id,
            $record->reference,
            $record->period_start,
            $record->period_end,
            LiquidationStatus::from($record->status),
            $record->item_count,
            Money::of($record->total_value_cents, $record->currency),
            $record->confirmed_at !== null ? new DateTimeImmutable($record->confirmed_at) : null,
        );
    }

    /**
     * Fila de la tabla `warehouse_liquidations`.
     *
     * @return array{id: string, node_id: string, reference: string, period_start: string, period_end: string, status: string, item_count: int, total_value_cents: int, currency: string, confirmed_at: ?string}
     */
    public function toRow(WarehouseLiquidation $liquidation): array
    {
        return [
            'id' => $liquidation->id()->toString(),
            'node_id' => $liquidation->nodeId(),
            'reference' => $liquidation->reference(),
            'period_start' => $liquidation->periodStart(),
            'period_end' => $liquidation->periodEnd(),
            'status' => $liquidation->status()->value,
            'item_count' => $liquidation->itemCount(),
            'total_value_cents' => $liquidation->total()->cents,
            'currency' => $liquidation->total()->currency,
            'confirmed_at' => $liquidation->confirmedAt()?->format('Y-m-d\TH:i:sP'),
        ];
    }
}
