<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Asiento del ledger de inventario por ubicación: una variación de cantidad (`delta`) de un SKU en una
 * ubicación, con su motivo y el instante en que ocurrió. Inmutable; el ledger es append-only.
 *
 * Lleva además, de forma OPCIONAL y retrocompatible, la dimensión de lote/serie/vencimiento del movimiento
 * (W-003/W-087) y una referencia de correlación `ref` (W-004/W-089): el `transfer_ref` compartido por los
 * dos asientos de una transferencia, o el `pick_ref` que originó un pick confirmado.
 */
final readonly class StockMovement
{
    public function __construct(
        public LocationStockId $locationStockId,
        public WarehouseLocationId $locationId,
        public string $nodeId,
        public string $sku,
        public int $delta,
        public string $reason,
        public DateTimeImmutable $occurredAt,
        public ?string $lot = null,
        public ?string $serial = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?string $ref = null,
    ) {}
}
