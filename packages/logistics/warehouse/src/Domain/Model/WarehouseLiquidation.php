<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\WarehouseLiquidationConfirmed;
use Logistics\Warehouse\Domain\Event\WarehouseLiquidationOpened;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\LiquidationStatus;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;

/**
 * Liquidación de bodega (5.2): agrupa los reingresos valorizados de un nodo en un período y suma su valor
 * total ajustado. Agregado raíz.
 *
 * La liquidación CONSUME los reingresos: al abrirse (`consume`) toma una lista de {@see ValuedReentry}
 * pendientes del mismo nodo, los marca liquidados (los muta y recoge sus eventos) y guarda el total. El
 * cálculo del total vive en el dominio —suma de valores ajustados, misma moneda— para que no pueda mentir.
 * `confirm` cierra la liquidación (terminal).
 *
 * Montos en centavos enteros (nunca float).
 */
final class WarehouseLiquidation extends AggregateRoot
{
    private function __construct(
        private readonly WarehouseLiquidationId $id,
        private readonly string $nodeId,
        private readonly string $reference,
        private readonly string $periodStart,
        private readonly string $periodEnd,
        private LiquidationStatus $status,
        private readonly int $itemCount,
        private readonly Money $total,
        private ?DateTimeImmutable $confirmedAt,
    ) {}

    /**
     * Abre una liquidación CONSUMIENDO los reingresos valorizados dados: suma su valor ajustado (deben
     * compartir nodo y moneda), los marca liquidados y graba `WarehouseLiquidationOpened`. Exige al menos un
     * reingreso: no se liquida la nada.
     *
     * @param list<ValuedReentry> $reentries reingresos pendientes del mismo nodo a consumir
     */
    public static function consume(
        WarehouseLiquidationId $id,
        string $nodeId,
        string $reference,
        string $periodStart,
        string $periodEnd,
        array $reentries,
        DateTimeImmutable $occurredAt,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw WarehouseException::because('La liquidación requiere un nodo.');
        }
        $reference = trim($reference);
        if ($reference === '') {
            throw WarehouseException::because('La liquidación requiere una referencia legible.');
        }
        if ($periodStart > $periodEnd) {
            throw WarehouseException::because('El período de la liquidación es inválido (inicio posterior al fin).');
        }
        if ($reentries === []) {
            throw WarehouseException::because('No hay reingresos valorizados pendientes para liquidar en ese nodo y período.');
        }

        $total = null;
        foreach ($reentries as $reentry) {
            if ($reentry->nodeId() !== $nodeId) {
                throw WarehouseException::because('Un reingreso pertenece a otro nodo: no puede entrar en esta liquidación.');
            }
            // La suma (Money::add) rechaza mezclar monedas; el primero fija la moneda de la liquidación.
            $total = $total === null ? $reentry->adjustedValue() : $total->add($reentry->adjustedValue());
        }
        // Garantizado no-null: la lista no está vacía (guarda anterior).
        $total ??= Money::zero();

        $liquidation = new self(
            $id,
            $nodeId,
            $reference,
            $periodStart,
            $periodEnd,
            LiquidationStatus::Open,
            count($reentries),
            $total,
            null,
        );

        // Consumir = marcar cada reingreso como liquidado (el agregado reingreso graba su propio evento).
        foreach ($reentries as $reentry) {
            $reentry->assignToLiquidation($id);
        }

        $liquidation->recordEvent(new WarehouseLiquidationOpened(
            $id->toString(),
            $nodeId,
            $reference,
            $periodStart,
            $periodEnd,
            count($reentries),
            $total->cents,
            $total->currency,
        ));

        return $liquidation;
    }

    /**
     * Reconstituye desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        WarehouseLiquidationId $id,
        string $nodeId,
        string $reference,
        string $periodStart,
        string $periodEnd,
        LiquidationStatus $status,
        int $itemCount,
        Money $total,
        ?DateTimeImmutable $confirmedAt,
    ): self {
        return new self(
            $id,
            $nodeId,
            $reference,
            $periodStart,
            $periodEnd,
            $status,
            $itemCount,
            $total,
            $confirmedAt,
        );
    }

    /**
     * Confirma la liquidación (cierre contable). Idempotente si ya está confirmada. Graba
     * `WarehouseLiquidationConfirmed`.
     */
    public function confirm(DateTimeImmutable $at): void
    {
        if ($this->status === LiquidationStatus::Confirmed) {
            return;
        }

        $this->status = LiquidationStatus::Confirmed;
        $this->confirmedAt = $at;
        $this->recordEvent(new WarehouseLiquidationConfirmed($this->id->toString(), $at->format('Y-m-d\TH:i:sP')));
    }

    public function id(): WarehouseLiquidationId
    {
        return $this->id;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function periodStart(): string
    {
        return $this->periodStart;
    }

    public function periodEnd(): string
    {
        return $this->periodEnd;
    }

    public function status(): LiquidationStatus
    {
        return $this->status;
    }

    public function itemCount(): int
    {
        return $this->itemCount;
    }

    public function total(): Money
    {
        return $this->total;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }
}
