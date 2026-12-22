<?php

declare(strict_types=1);

namespace Commerce\Cart\Application\Command\ApplyCoupon;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de aplicar (o limpiar) un código de cupón en el carrito. `couponCode` null o vacío limpia el
 * cupón. El descuento no se calcula acá: se re-evalúa al consultar el carrito y se congela en el checkout.
 */
final readonly class ApplyCoupon implements Command
{
    public function __construct(
        public string $cartId,
        public ?string $couponCode,
    ) {}
}
