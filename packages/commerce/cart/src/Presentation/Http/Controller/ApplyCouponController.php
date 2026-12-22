<?php

declare(strict_types=1);

namespace Commerce\Cart\Presentation\Http\Controller;

use Commerce\Cart\Application\Command\ApplyCoupon\ApplyCoupon;
use Commerce\Cart\Application\Query\GetCart\GetCart;
use Commerce\Cart\Application\ReadModel\CartView;
use Commerce\Cart\Presentation\Http\ApiController;
use Commerce\Cart\Presentation\Http\Request\ApplyCouponRequest;
use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Puerta channels: aplica (o limpia) el cupón del carrito (comando ApplyCoupon). Tras la escritura
 * síncrona devuelve el carrito actualizado con el descuento ya re-evaluado (200); 404 si no existe.
 */
final class ApplyCouponController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(ApplyCouponRequest $request, string $cart): JsonResponse
    {
        return $this->guard(function () use ($request, $cart): JsonResponse {
            /** @var string|null $couponCode */
            $couponCode = $request->input('coupon_code');

            $this->commands->dispatch(new ApplyCoupon(
                cartId: $cart,
                couponCode: $couponCode,
            ));

            /** @var CartView|null $view */
            $view = $this->queries->ask(new GetCart($cart));

            if ($view === null) {
                return $this->error('cart_not_found', "Cart {$cart} not found.", 404);
            }

            return $this->data($view->toArray());
        });
    }
}
