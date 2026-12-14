<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Contract;

use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Procurement\Domain\ValueObject\SupplierId;

/**
 * Puerto de persistencia de proveedores. La implementación vive en Infrastructure.
 */
interface SupplierRepository
{
    public function nextIdentity(): SupplierId;

    /**
     * Upsert del proveedor por id.
     */
    public function save(Supplier $supplier): void;

    public function findById(SupplierId $id): ?Supplier;

    /**
     * @return list<Supplier>
     */
    public function all(): array;

    /**
     * Lista proveedores con filtro opcional por estado, ordenados por razón social.
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar, para no
     * materializar toda la tabla en memoria.
     *
     * @return list<Supplier>
     */
    public function filter(?string $status, ?int $limit = null, ?int $offset = null): array;

    /**
     * Cuenta los proveedores que cumplen el MISMO filtro que `filter`, para el total de la paginación.
     */
    public function countFilter(?string $status): int;
}
