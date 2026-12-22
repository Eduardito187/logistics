<?php

declare(strict_types=1);

namespace Commerce\Cart\Application\Query\GetCartBySession;

use Commerce\Cart\Application\Contract\PromotionEvaluator;
use Commerce\Cart\Application\ReadModel\CartView;
use Commerce\Cart\Application\Support\CartPromotions;
use Commerce\Cart\Domain\Contract\CartRepository;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve el carrito abierto de una sesión (con el descuento de promociones re-evaluado en lectura), o
 * null si no existe.
 *
 * @implements QueryHandler<GetCartBySession, CartView|null>
 */
final readonly class GetCartBySessionHandler implements QueryHandler
{
    public function __construct(
        private CartRepository $carts,
        private PromotionEvaluator $promotions,
    ) {}

    public function handle(Query $query): ?CartView
    {
        assert($query instanceof GetCartBySession);

        $cart = $this->carts->findBySession($query->sessionId);

        return $cart !== null ? CartPromotions::viewOf($cart, $this->promotions) : null;
    }
}
