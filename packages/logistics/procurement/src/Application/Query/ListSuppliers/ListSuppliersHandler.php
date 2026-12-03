<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\ListSuppliers;

use Logistics\Procurement\Application\ReadModel\SupplierView;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve la lista de proveedores como proyecciones de lectura, con filtro opcional por estado.
 *
 * @implements QueryHandler<ListSuppliers, list<SupplierView>>
 */
final readonly class ListSuppliersHandler implements QueryHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
    ) {}

    /**
     * @return list<SupplierView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListSuppliers);

        $suppliers = $this->suppliers->all();
        if ($query->status !== null) {
            $suppliers = array_values(array_filter(
                $suppliers,
                static fn (Supplier $supplier): bool => $supplier->status()->value === $query->status,
            ));
        }

        return array_map(
            static fn (Supplier $supplier): SupplierView => SupplierView::fromDomain($supplier),
            $suppliers,
        );
    }
}
