<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\GridPlacement;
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

    /**
     * Resuelve en BLOQUE los ids de un conjunto de códigos de un nodo (sin N+1): devuelve un mapa código→id
     * SOLO para los que ya existen. Lo usa el diseñador visual (BuildWarehouseFromBlueprint) para saber qué
     * ubicaciones crear y cuáles reubicar. Los códigos se comparan normalizados (mayúsculas).
     *
     * @param  list<string>          $codes
     * @return array<string, string> código (mayúsculas) → location_id
     */
    public function idsByCode(string $nodeId, array $codes): array;

    /**
     * Ids de las ubicaciones ACTIVAS de un nodo que todavía NO tienen coordenadas (pos_x nula), en orden
     * estable por código. Las consume el generador automático de grilla (F11.1) para colocarlas. Es una
     * lectura acotada por id (no carga agregados): la grilla coloca cientos/miles de bins sin N+1.
     *
     * @return list<string>
     */
    public function unplacedBinIds(string $nodeId): array;

    /**
     * Persiste la geometría de MUCHOS bins en una ÚNICA transacción batcheada (sin un UPDATE por bin):
     * clave de la optimización del gemelo 3D. No emite eventos de dominio: es configuración espacial, no
     * un hecho de inventario (igual que SetNodeLayout). Idempotente: reaplicar las mismas coordenadas no
     * cambia el resultado.
     *
     * @param list<GridPlacement> $placements
     */
    public function saveGeometries(array $placements): void;
}
