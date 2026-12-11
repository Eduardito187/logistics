<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\GetBondedEntryByReference;

use Logistics\Shared\Application\Query\Query;

/**
 * Devuelve una entrada en depósito por su referencia humana de negocio (`BOND-000123`), no por UUID
 * (I-033/I-058).
 */
final readonly class GetBondedEntryByReference implements Query
{
    public function __construct(
        public string $reference,
    ) {}
}
