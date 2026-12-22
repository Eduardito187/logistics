<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Query\GetBusinessRule;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide una regla por su id.
 */
final readonly class GetBusinessRule implements Query
{
    public function __construct(
        public string $ruleId,
    ) {}
}
