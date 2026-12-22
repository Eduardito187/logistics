<?php

declare(strict_types=1);

namespace Commerce\Pricing\Application\Query\ListPrices;

use Commerce\Pricing\Application\ReadModel\PriceView;
use Commerce\Pricing\Domain\Contract\PriceListRepository;
use Commerce\Pricing\Domain\ValueObject\Money;
use Commerce\Pricing\Domain\ValueObject\PriceListId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve los precios de una lista como proyecciones de lectura.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListPrices, list<PriceView>|Page<PriceView>>
 */
final readonly class ListPricesHandler implements QueryHandler
{
    public function __construct(
        private PriceListRepository $priceLists,
    ) {}

    /**
     * @return list<PriceView>|Page<PriceView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListPrices);

        $listId = PriceListId::fromString($query->priceListId);
        $priceListId = $query->priceListId;

        $toView =
            /**
             * @param array{sku: string, gross_amount: Money} $row
             */
            static fn (array $row): PriceView => PriceView::fromPrimitives($priceListId, $row['sku'], $row['gross_amount']);

        if ($query->limit === null) {
            return array_map($toView, $this->priceLists->listPrices($listId));
        }

        $views = array_map($toView, $this->priceLists->listPrices($listId, $query->limit, $query->offset));

        return new Page($views, $this->priceLists->countPrices($listId));
    }
}
