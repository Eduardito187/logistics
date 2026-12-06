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
}
