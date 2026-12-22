<?php

declare(strict_types=1);

namespace Commerce\Orders\Application\Command\PlaceOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de crear una orden en el checkout, a partir de una instantánea del carrito (líneas con
 * precio congelado) y los datos de entrega.
 */
final readonly class PlaceOrder implements Command
{
    /**
     * @param list<array{sku: string, product_name: string, unit_price_cents: int, quantity: int}> $lines
     */
    public function __construct(
        public string $customerName,
        public string $addressText,
        public array $lines,
        public ?string $customerId = null,
        public ?string $addressReference = null,
        public ?string $phone = null,
        public ?string $email = null,
        public string $currency = 'BOB',
        public ?string $cartId = null,
        // Financiamiento: 'cash' (default), 'credit_with_initial' o 'credit_without_initial'. Lo fija el
        // canal/POS; define qué habilita el paso a procesando (pago, o contrato [+ inicial]).
        public string $financing = 'cash',
        // Referencia externa legible del pedido (el correlativo que manda el servicio: numérico o
        // alfanumérico). Si llega, es la que ve el chofer/cliente y la que va a shipments.order_reference.
        public ?string $reference = null,
        // Descuento de promociones congelado al checkout, en centavos (0 = sin descuento). Lo calcula el
        // checkout orquestado (PlaceOrderFromCart) evaluando promociones una sola vez; el alta directa de
        // orden (POS/servicio técnico) lo deja en 0 salvo que lo informe.
        public int $discountCents = 0,
    ) {}
}
