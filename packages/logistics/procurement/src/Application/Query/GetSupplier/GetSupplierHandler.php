<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\GetSupplier;

use Logistics\Procurement\Application\ReadModel\SupplierView;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve un proveedor por su id, o null si no existe.
 *
 * @implements QueryHandler<GetSupplier, SupplierView|null>
 */
final readonly class GetSupplierHandler implements QueryHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
    ) {}

    public function handle(Query $query): ?SupplierView
    {
        assert($query instanceof GetSupplier);

        $supplier = $this->suppliers->findById(SupplierId::fromString($query->supplierId));

        return $supplier !== null ? SupplierView::fromDomain($supplier) : null;
    }
}
