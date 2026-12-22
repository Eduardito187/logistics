<?php

declare(strict_types=1);

namespace Commerce\Cart\Application\Command\ApplyCoupon;

use Commerce\Cart\Domain\Contract\CartRepository;
use Commerce\Cart\Domain\Exception\CartException;
use Commerce\Cart\Domain\ValueObject\CartId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Aplica (o limpia) el cupón del carrito y persiste. Idempotente: aplicar el mismo código no cambia nada.
 *
 * @implements CommandHandler<ApplyCoupon>
 */
final readonly class ApplyCouponHandler implements CommandHandler
{
    public function __construct(
        private CartRepository $carts,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ApplyCoupon);

        $cart = $this->carts->findById(CartId::fromString($command->cartId));
        if ($cart === null) {
            throw CartException::because('El carrito al que se aplica el cupón no existe.');
        }

        $cart->applyCoupon($command->couponCode);

        $this->carts->save($cart);
    }
}
