<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\GetInventorySummary;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el resumen agregado del inventario para los tiles de cabecera (SKUs, on-hand, reservado,
 * disponible y valor total). Filtro opcional por almacén; null = todos los almacenes.
 *
 * Es LECTURA agregada en SQL (una sola query), pensada para escalar a millones de lotes.
 */
final readonly class GetInventorySummary implements Query
{
    public function __construct(
        public ?string $warehouseId = null,
    ) {}
}
