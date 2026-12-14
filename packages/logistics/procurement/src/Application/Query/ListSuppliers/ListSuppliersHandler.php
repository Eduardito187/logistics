<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\ListSuppliers;

use Logistics\Procurement\Application\ReadModel\SupplierView;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve la lista de proveedores como proyecciones de lectura, con filtro opcional por estado.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListSuppliers, list<SupplierView>|Page<SupplierView>>
 */
final readonly class ListSuppliersHandler implements QueryHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
    ) {}

    /**
     * @return list<SupplierView>|Page<SupplierView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListSuppliers);

        $views = array_map(
            static fn (Supplier $supplier): SupplierView => SupplierView::fromDomain($supplier),
            $this->suppliers->filter($query->status, $query->limit, $query->offset),
        );

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->suppliers->countFilter($query->status));
    }
}
