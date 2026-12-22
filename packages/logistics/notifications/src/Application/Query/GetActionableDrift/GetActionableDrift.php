<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Query\GetActionableDrift;

use Logistics\Shared\Application\Query\Query;

/**
 * Resumen de divergencias de stock (drift) para el panel (B4), paginado. Por defecto trae solo las
 * ACCIONABLES (las que requieren revisión humana); con `onlyActionable = false` trae todas, incluidas las
 * informativas, para auditar los falsos positivos y calibrar los umbrales.
 */
final readonly class GetActionableDrift implements Query
{
    public function __construct(
        public int $limit = 100,
        public int $offset = 0,
        public bool $onlyActionable = true,
    ) {}
}
