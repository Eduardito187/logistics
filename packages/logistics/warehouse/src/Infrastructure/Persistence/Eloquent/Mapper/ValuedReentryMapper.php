<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseValuedReentryRecord;

/**
 * Traduce entre el agregado ValuedReentry (dominio) y su fila Eloquent. El valor ajustado se reconstruye
 * siempre desde base × factor (determinista), igual que al grabarlo.
 */
final class ValuedReentryMapper
{
    public function toDomain(WarehouseValuedReentryRecord $record): ValuedReentry
    {
        $valuation = AssetValuation::of(
            $record->condition_code,
            ValuationFactor::ofBasisPoints($record->factor_bp),
            Money::of($record->base_value_cents, $record->currency),
        );

        return ValuedReentry::reconstitute(
            ValuedReentryId::fromString($record->id),
            $record->node_id,
            $record->sku,
            $record->quantity,
            $valuation,
            $record->source_type,
            $record->source_reference,
            ValuedReentryStatus::from($record->status),
            $record->liquidation_id !== null ? WarehouseLiquidationId::fromString($record->liquidation_id) : null,
            new DateTimeImmutable($record->occurred_at),
        );
    }

    /**
     * Fila de la tabla `warehouse_valued_reentries`.
     *
     * @return array{id: string, node_id: string, sku: string, quantity: int, condition_code: string, factor_bp: int, base_value_cents: int, adjusted_value_cents: int, currency: string, source_type: string, source_reference: string, status: string, liquidation_id: ?string, occurred_at: string}
     */
    public function toRow(ValuedReentry $reentry): array
    {
        $valuation = $reentry->valuation();

        return [
            'id' => $reentry->id()->toString(),
            'node_id' => $reentry->nodeId(),
            'sku' => $reentry->sku(),
            'quantity' => $reentry->quantity(),
            'condition_code' => $valuation->conditionCode,
            'factor_bp' => $valuation->factor->basisPoints,
            'base_value_cents' => $valuation->baseValue->cents,
            'adjusted_value_cents' => $valuation->adjustedValue->cents,
            'currency' => $valuation->baseValue->currency,
            'source_type' => $reentry->sourceType(),
            'source_reference' => $reentry->sourceReference(),
            'status' => $reentry->status()->value,
            'liquidation_id' => $reentry->liquidationId()?->toString(),
            'occurred_at' => $reentry->occurredAt()->format('Y-m-d\TH:i:sP'),
        ];
    }
}
