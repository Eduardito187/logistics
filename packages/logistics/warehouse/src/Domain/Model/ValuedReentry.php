<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\ValuedReentryLiquidated;
use Logistics\Warehouse\Domain\Event\ValuedReentryRecorded;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;

/**
 * Reingreso valorizado a bodega (5.2): un activo devuelto o reparado que vuelve al stock de un nodo con su
 * VALOR AJUSTADO (condición → factor → valor). Agregado raíz.
 *
 * Nace `pending` cuando el reactor de una orden de servicio resuelta (reparación) —o una devolución— lo
 * registra, y pasa a `liquidated` cuando una liquidación de bodega lo consume. El `sourceType`/`sourceRef`
 * atan el reingreso a su origen (orden de servicio, devolución) para la trazabilidad y la idempotencia: el
 * repositorio no deja dos reingresos para el mismo (origen, SKU).
 *
 * El valor NO se guarda suelto: lo custodia el VO {@see AssetValuation}, que deriva siempre el ajustado del
 * base y el factor. Montos en centavos enteros (nunca float).
 */
final class ValuedReentry extends AggregateRoot
{
    private function __construct(
        private readonly ValuedReentryId $id,
        private readonly string $nodeId,
        private readonly string $sku,
        private readonly int $quantity,
        private readonly AssetValuation $valuation,
        private readonly string $sourceType,
        private readonly string $sourceReference,
        private ValuedReentryStatus $status,
        private ?WarehouseLiquidationId $liquidationId,
        private readonly DateTimeImmutable $occurredAt,
    ) {}

    /**
     * Registra el reingreso valorizado de un activo a un nodo. Exige nodo y SKU, cantidad positiva y un
     * origen identificable. Nace `pending`. Graba `ValuedReentryRecorded`.
     */
    public static function record(
        ValuedReentryId $id,
        string $nodeId,
        string $sku,
        int $quantity,
        AssetValuation $valuation,
        string $sourceType,
        string $sourceReference,
        DateTimeImmutable $occurredAt,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw WarehouseException::because('El reingreso valorizado requiere un nodo.');
        }
        $sku = trim($sku);
        if ($sku === '') {
            throw WarehouseException::because('El reingreso valorizado requiere un SKU.');
        }
        if ($quantity <= 0) {
            throw WarehouseException::because("La cantidad del reingreso debe ser positiva: {$quantity}.");
        }
        $sourceType = trim($sourceType);
        $sourceReference = trim($sourceReference);
        if ($sourceType === '' || $sourceReference === '') {
            throw WarehouseException::because('El reingreso valorizado requiere un origen (tipo y referencia).');
        }

        $reentry = new self(
            $id,
            $nodeId,
            $sku,
            $quantity,
            $valuation,
            $sourceType,
            $sourceReference,
            ValuedReentryStatus::Pending,
            null,
            $occurredAt,
        );
        $reentry->recordEvent(new ValuedReentryRecorded(
            $id->toString(),
            $nodeId,
            $sku,
            $quantity,
            $valuation->conditionCode,
            $valuation->factor->basisPoints,
            $valuation->baseValue->cents,
            $valuation->adjustedValue->cents,
            $valuation->baseValue->currency,
            $sourceType,
            $sourceReference,
        ));

        return $reentry;
    }

    /**
     * Reconstituye desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        ValuedReentryId $id,
        string $nodeId,
        string $sku,
        int $quantity,
        AssetValuation $valuation,
        string $sourceType,
        string $sourceReference,
        ValuedReentryStatus $status,
        ?WarehouseLiquidationId $liquidationId,
        DateTimeImmutable $occurredAt,
    ): self {
        return new self(
            $id,
            $nodeId,
            $sku,
            $quantity,
            $valuation,
            $sourceType,
            $sourceReference,
            $status,
            $liquidationId,
            $occurredAt,
        );
    }

    /**
     * Lo consume una liquidación: pasa de `pending` a `liquidated` y queda atado a esa liquidación. No se
     * puede consumir dos veces (ya liquidado). Graba `ValuedReentryLiquidated`.
     */
    public function assignToLiquidation(WarehouseLiquidationId $liquidationId): void
    {
        if ($this->status === ValuedReentryStatus::Liquidated) {
            throw WarehouseException::because('El reingreso ya fue consumido por una liquidación.');
        }

        $this->status = ValuedReentryStatus::Liquidated;
        $this->liquidationId = $liquidationId;
        $this->recordEvent(new ValuedReentryLiquidated($this->id->toString(), $liquidationId->toString()));
    }

    /**
     * Valor ajustado que este reingreso aporta a una liquidación.
     */
    public function adjustedValue(): Money
    {
        return $this->valuation->adjustedValue;
    }

    public function id(): ValuedReentryId
    {
        return $this->id;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function valuation(): AssetValuation
    {
        return $this->valuation;
    }

    public function sourceType(): string
    {
        return $this->sourceType;
    }

    public function sourceReference(): string
    {
        return $this->sourceReference;
    }

    public function status(): ValuedReentryStatus
    {
        return $this->status;
    }

    public function liquidationId(): ?WarehouseLiquidationId
    {
        return $this->liquidationId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
