<?php

declare(strict_types=1);

namespace Commerce\Cart\Application\Contract;

/**
 * Puerto de evaluación de promociones para el carrito. Es un PUERTO de Application: la implementación
 * vive en Infrastructure y despacha la consulta `EvaluatePromotions` del contexto `promotions` por el
 * bus CQRS, sin acoplar `cart` al dominio de `promotions` (cada contexto sigue extraíble a microservicio;
 * la lectura cruzada se haría por red al partirse).
 *
 * Entrada y salida son primitivos: subtotal en centavos, canal (Retail|B2B|C2C) y (opcional) código de
 * cupón; devuelve el descuento total a aplicar y si corresponde envío gratis. El cálculo del descuento es
 * dominio puro del otro contexto; acá solo se consume el resultado.
 */
interface PromotionEvaluator
{
    /**
     * @return array{total_discount_cents: int, free_shipping: bool, applied: list<array{promotion_id: string, name: string, discount_cents: int, free_shipping: bool}>}
     */
    public function evaluate(int $subtotalCents, string $channel, ?string $couponCode): array;
}
