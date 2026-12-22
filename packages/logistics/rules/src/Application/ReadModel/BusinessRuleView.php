<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\ReadModel;

use Logistics\Rules\Domain\Model\BusinessRule;

/**
 * Proyección de lectura de una regla para listados, consola y (a futuro) admin/API. Primitivos: la
 * condición y la acción viajan como arrays, no como objetos de dominio.
 */
final readonly class BusinessRuleView
{
    /**
     * @param array{field: string|null, operator: string, value: string|null, window_seconds: int|null} $condition
     * @param array{type: string, params: array<string, string>}                                         $action
     */
    private function __construct(
        public string $id,
        public string $name,
        public string $triggerEvent,
        public array $condition,
        public array $action,
        public int $priority,
        public bool $active,
    ) {}

    public static function fromDomain(BusinessRule $rule): self
    {
        return new self(
            $rule->id()->toString(),
            $rule->name(),
            $rule->triggerEvent(),
            $rule->condition()->toArray(),
            $rule->action()->toArray(),
            $rule->priority(),
            $rule->isActive(),
        );
    }

    /**
     * @return array{id: string, name: string, trigger_event: string, condition: array{field: string|null, operator: string, value: string|null, window_seconds: int|null}, action: array{type: string, params: array<string, string>}, priority: int, active: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'trigger_event' => $this->triggerEvent,
            'condition' => $this->condition,
            'action' => $this->action,
            'priority' => $this->priority,
            'active' => $this->active,
        ];
    }
}
