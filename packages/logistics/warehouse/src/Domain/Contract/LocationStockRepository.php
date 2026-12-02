<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Puerto de persistencia del inventario por ubicación (lado de ESCRITURA). El ledger de movimientos es
 * append-only. La implementación vive en Infrastructure.
 */
interface LocationStockRepository
{
    public function nextIdentity(): LocationStockId;

    /**
     * Upsert del inventario por id.
     */
    public function save(LocationStock $stock): void;

    public function findById(LocationStockId $id): ?LocationStock;

    /**
     * Inventario vigente de un SKU en una ubicación (clave natural), o null si el producto no está ubicado
     * ahí todavía.
     */
    public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock;

    /**
     * Registra un asiento en el ledger de movimientos (append-only).
     */
    public function appendMovement(StockMovement $movement): void;
}
