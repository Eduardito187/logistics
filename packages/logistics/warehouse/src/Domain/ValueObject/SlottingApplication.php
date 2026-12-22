<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Contract\SlottingApplicationLedger;

/**
 * Un movimiento de auto-slotting YA APLICADO (B2): el "antes/después" ejecutado como put-away real, con su
 * métrica de ahorro. Es la unidad que persiste el {@see SlottingApplicationLedger}
 * para (a) la IDEMPOTENCIA por `moveKey` (clave estable por propuesta: reaplicar no mueve stock dos veces) y
 * (b) la MEDICIÓN del lazo (metros ahorrados al frente de picking, sumables por nodo).
 *
 * PHP puro, inmutable. `source` es `manual` (aprobación humana, por defecto) o `auto` (auto-apply bajo umbral).
 * `ref` correlaciona los dos asientos del ledger de inventario que generó el movimiento.
 */
final readonly class SlottingApplication
{
    public function __construct(
        public string $moveKey,
        public string $nodeId,
        public string $sku,
        public string $originLocationId,
        public string $destinationLocationId,
        public int $quantity,
        public ?float $distanceBeforeM,
        public ?float $distanceAfterM,
        public float $gainM,
        public float $confidence,
        public string $source,
        public string $ref,
        public DateTimeImmutable $appliedAt,
    ) {}
}
