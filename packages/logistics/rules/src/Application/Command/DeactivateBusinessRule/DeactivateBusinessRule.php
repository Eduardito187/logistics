<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\DeactivateBusinessRule;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de desactivar una regla (deja de evaluarse).
 */
final readonly class DeactivateBusinessRule implements Command
{
    public function __construct(
        public string $ruleId,
    ) {}
}
