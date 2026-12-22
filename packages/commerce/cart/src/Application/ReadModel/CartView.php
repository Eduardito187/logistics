<?php

declare(strict_types=1);

namespace Commerce\Cart\Application\ReadModel;

use Commerce\Cart\Domain\Model\Cart;
use Commerce\Cart\Domain\ValueObject\CartLine;

/**
 * Proyección de lectura de un carrito para API y storefront. Primitivos: no expone dominio.
 *
 * Incluye el subtotal (suma de líneas), el descuento de promociones re-evaluado en lectura, el total neto
 * ya calculado (subtotal − descuento, nunca negativo), el indicador de envío gratis, el cupón aplicado y
 * qué promociones aplicaron. El descuento NO se persiste en el carrito: se recalcula en cada consulta
 * (precio dinámico); recién se congela como monto al crear la orden en el checkout (ver orders).
 */
final readonly class CartView
{
    /**
     * @param list<array{sku: string, product_name: string, unit_price_cents: int, qty: int, subtotal_cents: int}>  $lines
     * @param list<array{promotion_id: string, name: string, discount_cents: int, free_shipping: bool}>             $appliedPromotions
     */
    private function __construct(
        public string $id,
        public ?string $customerId,
        public string $sessionId,
        public string $status,
        public string $currency,
        public array $lines,
        public int $subtotalCents,
        public int $discountCents,
        public int $totalCents,
        public bool $freeShipping,
        public ?string $couponCode,
        public array $appliedPromotions,
    ) {}

    /**
     * Arma la vista a partir del agregado y del descuento ya evaluado por promociones. El total neto se
     * calcula acá (subtotal − descuento, topado a no-negativo) para no recomputarlo del lado consumidor.
     *
     * @param list<array{promotion_id: string, name: string, discount_cents: int, free_shipping: bool}> $appliedPromotions
     */
    public static function fromDomain(
        Cart $cart,
        int $discountCents = 0,
        bool $freeShipping = false,
        array $appliedPromotions = [],
    ): self {
        $subtotalCents = $cart->totalCents();
        $discountCents = max(0, min($discountCents, $subtotalCents));

        return new self(
            $cart->id()->toString(),
            $cart->customerId()?->value,
            $cart->sessionId(),
            $cart->status()->value,
            $cart->currency(),
            array_map(static fn (CartLine $line): array => $line->toArray(), $cart->lines()),
            $subtotalCents,
            $discountCents,
            max(0, $subtotalCents - $discountCents),
            $freeShipping,
            $cart->couponCode(),
            $appliedPromotions,
        );
    }

    /**
     * @return array{id: string, customer_id: ?string, session_id: string, status: string, currency: string, lines: list<array{sku: string, product_name: string, unit_price_cents: int, qty: int, subtotal_cents: int}>, subtotal_cents: int, discount_cents: int, total_cents: int, free_shipping: bool, coupon_code: ?string, applied_promotions: list<array{promotion_id: string, name: string, discount_cents: int, free_shipping: bool}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customerId,
            'session_id' => $this->sessionId,
            'status' => $this->status,
            'currency' => $this->currency,
            'lines' => $this->lines,
            'subtotal_cents' => $this->subtotalCents,
            'discount_cents' => $this->discountCents,
            'total_cents' => $this->totalCents,
            'free_shipping' => $this->freeShipping,
            'coupon_code' => $this->couponCode,
            'applied_promotions' => $this->appliedPromotions,
        ];
    }
}
