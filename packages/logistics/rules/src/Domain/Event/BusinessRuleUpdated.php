<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se editó la definición de una regla (nombre, disparador, condición, acción o prioridad). Inerte para
 * el resto de la plataforma (prefijo `rules.` sin reactor).
 */
final readonly class BusinessRuleUpdated extends BaseDomainEvent
{
    /**
     * @param array{field: string|null, operator: string, value: string|null, window_seconds: int|null} $condition
     * @param array{type: string, params: array<string, string>}                                         $action
     */
    public function __construct(
        string $aggregateId,
        public string $name,
        public string $triggerEvent,
        public array $condition,
        public array $action,
        public int $priority,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'rules.business_rule_updated';
    }

    public function payload(): array
    {
        return [
            'name' => $this->name,
            'trigger_event' => $this->triggerEvent,
            'condition' => $this->condition,
            'action' => $this->action,
            'priority' => $this->priority,
        ];
    }
}
