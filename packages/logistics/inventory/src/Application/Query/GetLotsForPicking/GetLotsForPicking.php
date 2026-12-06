<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\GetLotsForPicking;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide los lotes de un almacén/sku con disponible > 0, ORDENADOS para picking.
 *
 * `strategy` = 'fefo' (vence primero, default) | 'fifo' (entra primero). Deja el orden de consumo listo
 * para que el pick real (ola II) tome el lote correcto. Filtro opcional por dueño.
 */
final readonly class GetLotsForPicking implements Query
{
    public function __construct(
        public string $warehouseId,
        public string $sku,
        public string $strategy = 'fefo',
        public ?string $ownerPartyId = null,
        public int $limit = 100,
    ) {}
}
