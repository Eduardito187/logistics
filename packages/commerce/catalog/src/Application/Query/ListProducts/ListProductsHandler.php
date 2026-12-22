<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Query\ListProducts;

use Commerce\Catalog\Application\ReadModel\ProductView;
use Commerce\Catalog\Domain\Contract\ProductRepository;
use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\ProductStatus;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista productos (todos o filtrados por estado) como ReadModels.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListProducts, list<ProductView>|Page<ProductView>>
 */
final readonly class ListProductsHandler implements QueryHandler
{
    public function __construct(
        private ProductRepository $products,
    ) {}

    /**
     * @return list<ProductView>|Page<ProductView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListProducts);

        $status = $query->status !== null ? ProductStatus::fromLoose($query->status) : null;

        if ($query->limit === null) {
            $products = $status !== null
                ? $this->products->listByStatus($status)
                : $this->products->all();

            return array_map(
                static fn (Product $product): ProductView => ProductView::fromDomain($product),
                $products,
            );
        }

        $views = array_map(
            static fn (Product $product): ProductView => ProductView::fromDomain($product),
            $this->products->filter($status, $query->limit, $query->offset),
        );

        return new Page($views, $this->products->countFilter($status));
    }
}
