<?php

declare(strict_types=1);

namespace Logistics\Sellers\Application\Query\ListSellers;

use Logistics\Sellers\Application\ReadModel\SellerView;
use Logistics\Sellers\Domain\Contract\SellerRepository;
use Logistics\Sellers\Domain\Model\Seller;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve la lista de sellers como proyecciones de lectura, con filtro opcional por estado.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListSellers, list<SellerView>|Page<SellerView>>
 */
final readonly class ListSellersHandler implements QueryHandler
{
    public function __construct(
        private SellerRepository $sellers,
    ) {}

    /**
     * @return list<SellerView>|Page<SellerView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListSellers);

        $views = array_map(
            static fn (Seller $seller): SellerView => SellerView::fromDomain($seller),
            $this->sellers->filter($query->status, $query->limit, $query->offset),
        );

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->sellers->countFilter($query->status));
    }
}
