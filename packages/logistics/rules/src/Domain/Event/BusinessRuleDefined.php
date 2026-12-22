<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se definió una regla de negocio nueva. Evento INERTE para el resto de la plataforma: el prefijo
 * `rules.` no tiene reactor en el outbox (cae al dispatcher por defecto, solo log). Se emite por
 * consistencia DDD y para futuros usos (p. ej. invalidar una caché de reglas).
 */
final readonly class BusinessRuleDefined extends BaseDomainEvent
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
        public bool $active,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'rules.business_rule_defined';
    }

    public function payload(): array
    {
        return [
            'name' => $this->name,
            'trigger_event' => $this->triggerEvent,
            'condition' => $this->condition,
            'action' => $this->action,
            'priority' => $this->priority,
            'active' => $this->active,
        ];
    }
}
