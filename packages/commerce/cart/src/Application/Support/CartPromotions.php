<?php

declare(strict_types=1);

namespace Commerce\Cart\Application\Support;

use Commerce\Cart\Application\Contract\PromotionEvaluator;
use Commerce\Cart\Application\ReadModel\CartView;
use Commerce\Cart\Domain\Model\Cart;

/**
 * Punto único donde la capa de aplicación del carrito evalúa las promociones y arma la `CartView` con el
 * descuento aplicado. Lo comparten las consultas GetCart y GetCartBySession para no duplicar la lógica.
 *
 * El descuento se re-evalúa en cada lectura (precio dinámico): un carrito sin cambios da el mismo total
 * (la evaluación es determinística para un mismo conjunto de promociones activas e instante). El monto
 * recién se congela al crear la orden en el checkout (ver orders).
 */
final class CartPromotions
{
    /**
     * Canal del storefront. El carrito no guarda canal: hoy la venta al público es Retail. Las promociones
     * con canal nulo aplican a todos los canales (ver PromotionConditions::channelMatches).
     */
    private const CHANNEL = 'Retail';

    public static function viewOf(Cart $cart, PromotionEvaluator $promotions): CartView
    {
        $quote = $promotions->evaluate($cart->totalCents(), self::CHANNEL, $cart->couponCode());

        return CartView::fromDomain(
            $cart,
            $quote['total_discount_cents'],
            $quote['free_shipping'],
            $quote['applied'],
        );
    }
}
