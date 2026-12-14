<?php

declare(strict_types=1);

namespace Logistics\Labels\Application\Query\GetOrderLabelIds;

use Logistics\Shared\Application\Query\Query;

/**
 * `label_id` de las etiquetas emitidas de un pedido (por `order_id`). Lo usa la auditoría del ciclo de vida
 * de la etiqueta cuando el pedido se reasigna a otro camión, sin tocar `labels_emitted` desde otro contexto.
 */
final readonly class GetOrderLabelIds implements Query
{
    public function __construct(
        public string $orderReference,
    ) {}
}
