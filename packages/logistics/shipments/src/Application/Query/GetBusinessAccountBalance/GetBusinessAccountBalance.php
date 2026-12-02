<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetBusinessAccountBalance;

use Logistics\Shared\Application\Query\Query;

/**
 * Saldo «x de n» (backorder) por CUENTA B2B: el saldo de cada envío de la cuenta. Vacío si la cuenta no
 * tiene envíos o el id no tiene forma de UUID.
 */
final readonly class GetBusinessAccountBalance implements Query
{
    public function __construct(
        public string $businessAccountId,
    ) {}
}
