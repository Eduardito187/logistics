<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Query\GetServiceOrder;

use Logistics\Shared\Application\Query\Query;

/**
 * Consulta el detalle de una orden de servicio por su id.
 */
final readonly class GetServiceOrder implements Query
{
    public function __construct(
        public string $serviceOrderId,
    ) {}
}
