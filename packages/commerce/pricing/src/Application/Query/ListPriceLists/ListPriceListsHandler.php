<?php

declare(strict_types=1);

namespace Commerce\Pricing\Application\Query\ListPriceLists;

use Commerce\Pricing\Application\ReadModel\PriceListView;
use Commerce\Pricing\Domain\Contract\PriceListRepository;
use Commerce\Pricing\Domain\Model\PriceList;
use Commerce\Pricing\Domain\ValueObject\Channel;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve las listas de precios como proyecciones de lectura, con filtro opcional por canal.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListPriceLists, list<PriceListView>|Page<PriceListView>>
 */
final readonly class ListPriceListsHandler implements QueryHandler
{
    public function __construct(
        private PriceListRepository $priceLists,
    ) {}

    /**
     * @return list<PriceListView>|Page<PriceListView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListPriceLists);

        $channel = $query->channel !== null ? Channel::from($query->channel) : null;

        if ($query->limit === null) {
            $lists = $this->priceLists->all();
            if ($channel !== null) {
                $lists = array_values(array_filter(
                    $lists,
                    static fn (PriceList $list): bool => $list->channel()->value === $channel->value,
                ));
            }

            return array_map(static fn (PriceList $list): PriceListView => PriceListView::fromDomain($list), $lists);
        }

        $views = array_map(
            static fn (PriceList $list): PriceListView => PriceListView::fromDomain($list),
            $this->priceLists->filter($channel, $query->limit, $query->offset),
        );

        return new Page($views, $this->priceLists->countFilter($channel));
    }
}
