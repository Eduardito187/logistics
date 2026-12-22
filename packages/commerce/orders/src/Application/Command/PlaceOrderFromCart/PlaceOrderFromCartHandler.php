<?php

declare(strict_types=1);

namespace Commerce\Orders\Application\Command\PlaceOrderFromCart;

use Commerce\Orders\Application\Command\PlaceOrder\PlaceOrder;
use Commerce\Orders\Application\Contract\CartSnapshotReader;
use Commerce\Orders\Application\Contract\PromotionEvaluator;
use Commerce\Orders\Domain\Exception\OrdersException;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Orquesta carrito → orden en el checkout: lee la instantánea del carrito y, reutilizando la lógica de
 * creación de orden, despacha `PlaceOrder` por el bus (una sola fuente de verdad para crear la orden;
 * no se reconstruye el agregado acá). Si el carrito no existe o está vacío, lanza una excepción de
 * dominio (el controller la traduce a 422).
 *
 * El precio viene congelado del carrito (client-side pricing): NO se consulta `pricing`. Los datos de
 * entrega llegan en el comando (el carrito no los guarda). La conversión del carrito NO se dispara acá:
 * va desacoplada por outbox (ver OrderPlacedCartConverter en el contexto `cart`).
 *
 * Promociones (M3): se evalúan UNA sola vez acá —sobre el subtotal de la instantánea, el canal del
 * storefront y el cupón del carrito— y el descuento se CONGELA en la orden como monto. La orden no
 * re-evalúa promociones en lectura (el descuento ya quedó fijado al checkout).
 *
 * @implements CommandHandler<PlaceOrderFromCart>
 */
final readonly class PlaceOrderFromCartHandler implements CommandHandler
{
    /**
     * Canal del storefront. El carrito no guarda canal: hoy la venta al público es Retail (coincide con
     * el canal usado al evaluar promociones en el carrito, así el descuento congelado es consistente).
     */
    private const CHANNEL = 'Retail';

    public function __construct(
        private CartSnapshotReader $carts,
        private CommandBus $commandBus,
        private PromotionEvaluator $promotions,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof PlaceOrderFromCart);

        $snapshot = $this->carts->snapshot($command->cartId);
        if ($snapshot === null) {
            throw OrdersException::because('El carrito del checkout no existe.');
        }
        if ($snapshot['lines'] === []) {
            throw OrdersException::because('No se puede crear una orden desde un carrito vacío.');
        }

        $subtotalCents = 0;
        foreach ($snapshot['lines'] as $line) {
            $subtotalCents += $line['unit_price_cents'] * $line['quantity'];
        }

        $quote = $this->promotions->evaluate($subtotalCents, self::CHANNEL, $snapshot['coupon_code']);

        $this->commandBus->dispatch(new PlaceOrder(
            customerName: $command->customerName,
            addressText: $command->addressText,
            lines: $snapshot['lines'],
            customerId: $snapshot['customer_id'],
            addressReference: $command->addressReference,
            phone: $command->phone,
            email: $command->email,
            currency: $snapshot['currency'],
            cartId: $command->cartId,
            financing: $command->financing,
            reference: $command->reference,
            discountCents: $quote['total_discount_cents'],
        ));
    }
}
