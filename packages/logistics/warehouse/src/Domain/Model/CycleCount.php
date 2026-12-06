<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\CycleCountRecorded;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Conteo cíclico de un SKU en una ubicación (F10.2): el registro de AUDITORÍA de una lectura física frente a
 * la cantidad del sistema. Agregado raíz.
 *
 * Nace cuando un operario cuenta físicamente una ubicación: guarda la cantidad del sistema al momento, la
 * cantidad contada y la diferencia (`delta = contada − sistema`). El conteo NO ajusta el inventario por sí
 * mismo; el ajuste (si hay diferencia) lo aplica el agregado LocationStock por la mecánica habitual. Este
 * agregado es el historial: se registra SIEMPRE, aunque el delta sea 0. Graba `CycleCountRecorded`.
 */
final class CycleCount extends AggregateRoot
{
    private function __construct(
        private readonly CycleCountId $id,
        private readonly string $nodeId,
        private readonly WarehouseLocationId $locationId,
        private readonly string $sku,
        private readonly int $systemQuantity,
        private readonly int $countedQuantity,
        private readonly int $delta,
        private readonly ?string $countedBy,
        private readonly DateTimeImmutable $countedAt,
    ) {}

    /**
     * Registra un conteo cíclico. Exige nodo y SKU, y cantidades no negativas. El delta se deriva siempre de
     * `contada − sistema` (nunca se recibe suelto). Graba `CycleCountRecorded`.
     */
    public static function record(
        CycleCountId $id,
        string $nodeId,
        WarehouseLocationId $locationId,
        string $sku,
        int $systemQuantity,
        int $countedQuantity,
        ?string $countedBy,
        DateTimeImmutable $countedAt,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw WarehouseException::because('El conteo cíclico requiere un nodo.');
        }
        $sku = trim($sku);
        if ($sku === '') {
            throw WarehouseException::because('El conteo cíclico requiere un SKU.');
        }
        if ($systemQuantity < 0) {
            throw WarehouseException::because("La cantidad del sistema no puede ser negativa: {$systemQuantity}.");
        }
        if ($countedQuantity < 0) {
            throw WarehouseException::because("La cantidad contada no puede ser negativa: {$countedQuantity}.");
        }

        $countedBy = $countedBy !== null ? trim($countedBy) : null;
        if ($countedBy === '') {
            $countedBy = null;
        }
        $delta = $countedQuantity - $systemQuantity;

        $cycleCount = new self(
            $id,
            $nodeId,
            $locationId,
            $sku,
            $systemQuantity,
            $countedQuantity,
            $delta,
            $countedBy,
            $countedAt,
        );
        $cycleCount->recordEvent(new CycleCountRecorded(
            $id->toString(),
            $nodeId,
            $locationId->toString(),
            $sku,
            $systemQuantity,
            $countedQuantity,
            $delta,
            $countedBy,
        ));

        return $cycleCount;
    }

    /**
     * Reconstituye desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        CycleCountId $id,
        string $nodeId,
        WarehouseLocationId $locationId,
        string $sku,
        int $systemQuantity,
        int $countedQuantity,
        int $delta,
        ?string $countedBy,
        DateTimeImmutable $countedAt,
    ): self {
        return new self(
            $id,
            $nodeId,
            $locationId,
            $sku,
            $systemQuantity,
            $countedQuantity,
            $delta,
            $countedBy,
            $countedAt,
        );
    }

    public function id(): CycleCountId
    {
        return $this->id;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function locationId(): WarehouseLocationId
    {
        return $this->locationId;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function systemQuantity(): int
    {
        return $this->systemQuantity;
    }

    public function countedQuantity(): int
    {
        return $this->countedQuantity;
    }

    public function delta(): int
    {
        return $this->delta;
    }

    public function countedBy(): ?string
    {
        return $this->countedBy;
    }

    public function countedAt(): DateTimeImmutable
    {
        return $this->countedAt;
    }
}
