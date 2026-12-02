<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Asiento del ledger de inventario por ubicación: una variación de cantidad (`delta`) de un SKU en una
 * ubicación, con su motivo y el instante en que ocurrió. Inmutable; el ledger es append-only.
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
    ) {}
}
