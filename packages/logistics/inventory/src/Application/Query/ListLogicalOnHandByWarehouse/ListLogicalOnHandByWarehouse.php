<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el on-hand LÓGICO por SKU de un almacén (sumando todos los dueños), para la reconciliación
 * físico↔lógico (OLA II). El coordinador cruza el resultado con el on-hand FÍSICO de warehouse
 * (`ListPhysicalOnHandByNode`), donde `warehouse.node_id ≡ inventory.warehouse_id`.
 */
final readonly class ListLogicalOnHandByWarehouse implements Query
{
    public function __construct(
        public string $warehouseId,
        public int $limit = 1000,
        // Cursor keyset: último SKU de la página previa; null = primera página. Sin OFFSET ni truncado fijo.
        public ?string $afterSku = null,
    ) {}
}
