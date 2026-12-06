<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\GetSkuVelocity;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide la velocidad de salida por SKU (y su clasificación ABC derivada) en un rango de fechas.
 *
 * `from`/`to` en ISO-8601; null aplica un rango razonable por defecto (últimos 30 días). Filtro opcional
 * por almacén. Es LECTURA on-demand: la clasificación ABC se calcula al vuelo, sin tabla ni proyección.
 */
final readonly class GetSkuVelocity implements Query
{
    public function __construct(
        public ?string $from = null,
        public ?string $to = null,
        public ?string $warehouseId = null,
        public int $limit = 500,
    ) {}
}
