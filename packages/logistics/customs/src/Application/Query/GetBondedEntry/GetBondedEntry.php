<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\GetBondedEntry;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide una entrada en depósito transitorio por su id.
 */
final readonly class GetBondedEntry implements Query
{
    public function __construct(
        public string $bondedEntryId,
    ) {}
}
