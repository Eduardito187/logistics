<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetShipmentBalance;

use Logistics\Shared\Application\Query\Query;

/**
 * Saldo «x de n» (backorder) de UN envío: entregado vs pendiente por SKU/bulto. Null si el envío no existe
 * o no tiene bultos.
 */
final readonly class GetShipmentBalance implements Query
{
    public function __construct(
        public string $shipmentId,
    ) {}
}
