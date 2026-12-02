<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;

/**
 * Puerto de persistencia de las liquidaciones de bodega (lado de ESCRITURA). La implementación vive en
 * Infrastructure.
 */
interface WarehouseLiquidationRepository
{
    public function nextIdentity(): WarehouseLiquidationId;

    /**
     * Upsert de la liquidación por id.
     */
    public function save(WarehouseLiquidation $liquidation): void;

    public function findById(WarehouseLiquidationId $id): ?WarehouseLiquidation;

    /**
     * ¿La referencia legible ya está usada? (única por nodo; el handler valida antes de abrir.)
     */
    public function referenceExists(string $nodeId, string $reference): bool;
}
