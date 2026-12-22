<?php

declare(strict_types=1);

namespace Commerce\Orders\Application\Contract;

/**
 * Puerto de evaluación de promociones para el checkout. Es un PUERTO de Application: la implementación
 * vive en Infrastructure y despacha la consulta `EvaluatePromotions` del contexto `promotions` por el
 * bus CQRS, sin acoplar `orders` al dominio de `promotions` (cada contexto sigue extraíble a
 * microservicio). El checkout lo invoca UNA sola vez para CONGELAR el descuento en la orden; la orden no
 * vuelve a evaluar promociones en lectura.
 *
 * Entrada/salida primitivas: subtotal en centavos, canal y (opcional) cupón; devuelve el descuento total.
 */
interface PromotionEvaluator
{
    /**
     * @return array{total_discount_cents: int, free_shipping: bool, applied: list<array{promotion_id: string, name: string, discount_cents: int, free_shipping: bool}>}
     */
    public function evaluate(int $subtotalCents, string $channel, ?string $couponCode): array;
}
