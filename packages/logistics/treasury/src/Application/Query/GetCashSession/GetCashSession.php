<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Query\GetCashSession;

use Logistics\Shared\Application\Query\Query;

/**
 * Devuelve una sesión de caja (COD) por su id, o null si no existe.
 */
final readonly class GetCashSession implements Query
{
    public function __construct(
        public string $cashSessionId,
    ) {}
}
