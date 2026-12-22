<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\ActivateBusinessRule;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de activar una regla (entra en evaluación). Activa NO significa ejecutar: en esta ola el
 * motor solo simula y audita, nunca despacha.
 */
final readonly class ActivateBusinessRule implements Command
{
    public function __construct(
        public string $ruleId,
    ) {}
}
