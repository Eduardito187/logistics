<?php

declare(strict_types=1);

namespace Commerce\Orders\Infrastructure\Promotions;

use Commerce\Orders\Application\Contract\PromotionEvaluator;
use Commerce\Promotions\Application\Query\EvaluatePromotions\EvaluatePromotions;
use Commerce\Promotions\Application\ReadModel\DiscountQuote;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Adaptador del puerto de promociones del checkout: despacha la consulta `EvaluatePromotions` por el bus
 * CQRS y devuelve su resultado en forma primitiva. El acoplamiento con `promotions` queda confinado a
 * este adaptador de Infrastructure (al extraer el contexto a microservicio, acá iría la llamada de red).
 */
final readonly class BusPromotionEvaluator implements PromotionEvaluator
{
    public function __construct(
        private QueryBus $queries,
    ) {}

    public function evaluate(int $subtotalCents, string $channel, ?string $couponCode): array
    {
        $quote = $this->queries->ask(new EvaluatePromotions($subtotalCents, $channel, $couponCode));
        assert($quote instanceof DiscountQuote);

        return $quote->toArray();
    }
}
