<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\UpdateBusinessRule;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de editar la definición de una regla existente (nombre, disparador, condición, acción,
 * prioridad). No cambia `active` (eso es activar/desactivar).
 */
final readonly class UpdateBusinessRule implements Command
{
    /**
     * @param array<string, string> $actionParams
     */
    public function __construct(
        public string $ruleId,
        public string $name,
        public string $triggerEvent,
        public string $conditionOperator,
        public ?string $conditionField = null,
        public ?string $conditionValue = null,
        public ?int $conditionWindowSeconds = null,
        public string $actionType = 'notify_supervisor',
        public array $actionParams = [],
        public int $priority = 0,
    ) {}
}
