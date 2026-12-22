<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\DeleteBusinessRule;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de eliminar una regla. Idempotente: borrar una inexistente no es error.
 */
final readonly class DeleteBusinessRule implements Command
{
    public function __construct(
        public string $ruleId,
    ) {}
}
