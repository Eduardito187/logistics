<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Query\GetPickWorklist;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide la lista de picking de un envío (qué recoger, de qué ubicación, qué falta). Null si no se armó.
 */
final readonly class GetPickWorklist implements Query
{
    public function __construct(
        public string $shipmentId,
    ) {}
}
