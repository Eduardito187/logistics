<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Puerto de persistencia del maestro de ubicaciones (lado de ESCRITURA). La implementación vive en
 * Infrastructure. Las lecturas de volumen (listados, ubicaciones de un SKU) pasan por WarehouseQueryStore.
 */
interface WarehouseLocationRepository
{
    public function nextIdentity(): WarehouseLocationId;

    /**
     * Upsert de la ubicación por id.
     */
    public function save(WarehouseLocation $location): void;

    public function findById(WarehouseLocationId $id): ?WarehouseLocation;

    /**
     * ¿Ya existe una ubicación con ese código en ese nodo? (El código es único por nodo.) El código se
     * compara ya normalizado (mayúsculas), igual que lo guarda el agregado.
     */
    public function codeExists(string $nodeId, string $code): bool;
}
