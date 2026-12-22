<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\DefineBusinessRule;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de definir una regla nueva. Entradas primitivas (no VOs del dominio); el handler las
 * convierte. La condición llega descompuesta en campo/operador/valor/ventana; la acción en tipo + params.
 */
final readonly class DefineBusinessRule implements Command
{
    /**
     * @param array<string, string> $actionParams
     */
    public function __construct(
        public string $name,
        public string $triggerEvent,
        public string $conditionOperator,
        public ?string $conditionField = null,
        public ?string $conditionValue = null,
        public ?int $conditionWindowSeconds = null,
        public string $actionType = 'notify_supervisor',
        public array $actionParams = [],
        public int $priority = 0,
        public bool $active = true,
    ) {}
}
