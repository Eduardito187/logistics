<?php

declare(strict_types=1);

namespace Commerce\Promotions\Application\Query\ListPromotions;

use Commerce\Promotions\Application\ReadModel\PromotionView;
use Commerce\Promotions\Domain\Contract\PromotionRepository;
use Commerce\Promotions\Domain\Model\Promotion;
use Commerce\Promotions\Domain\ValueObject\PromotionStatus;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista promociones (todas o filtradas por estado) como ReadModels.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListPromotions, list<PromotionView>|Page<PromotionView>>
 */
final readonly class ListPromotionsHandler implements QueryHandler
{
    public function __construct(
        private PromotionRepository $promotions,
    ) {}

    /**
     * @return list<PromotionView>|Page<PromotionView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListPromotions);

        $status = $query->status !== null ? PromotionStatus::fromLoose($query->status) : null;

        if ($query->limit === null) {
            $promotions = $this->promotions->all();
            if ($status !== null) {
                $promotions = array_values(array_filter(
                    $promotions,
                    static fn (Promotion $promotion): bool => $promotion->status() === $status,
                ));
            }

            return array_values(array_map(
                static fn (Promotion $promotion): PromotionView => PromotionView::fromDomain($promotion),
                $promotions,
            ));
        }

        $views = array_values(array_map(
            static fn (Promotion $promotion): PromotionView => PromotionView::fromDomain($promotion),
            $this->promotions->filter($status, $query->limit, $query->offset),
        ));

        return new Page($views, $this->promotions->countFilter($status));
    }
}
