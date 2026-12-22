<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Model;

use Logistics\Rules\Domain\Event\BusinessRuleActivated;
use Logistics\Rules\Domain\Event\BusinessRuleDeactivated;
use Logistics\Rules\Domain\Event\BusinessRuleDefined;
use Logistics\Rules\Domain\Event\BusinessRuleDeleted;
use Logistics\Rules\Domain\Event\BusinessRuleUpdated;
use Logistics\Rules\Domain\Exception\RulesException;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Domain\ValueObject\RuleAction;
use Logistics\Rules\Domain\ValueObject\RuleCondition;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Regla de negocio configurable: «cuando ocurre el evento `triggerEvent` [y el payload cumple
 * `condition`] entonces (HARÍA) `action`». La prioridad ordena la evaluación cuando varias reglas
 * comparten disparador; `active` dice si entra en evaluación.
 *
 * Agregado de ESCRITURA/configuración. La evaluación en sí (dry-run) vive en Application; el agregado
 * solo guarda la definición y sus invariantes. La identidad es inmutable; la definición es editable.
 */
final class BusinessRule extends AggregateRoot
{
    private function __construct(
        private readonly BusinessRuleId $id,
        private string $name,
        private string $triggerEvent,
        private RuleCondition $condition,
        private RuleAction $action,
        private int $priority,
        private bool $active,
    ) {}

    /**
     * Define una regla nueva y graba el evento. Arranca ACTIVA salvo que se indique lo contrario (pero
     * recordar: activa solo significa «se evalúa»; NUNCA ejecuta en esta ola).
     */
    public static function define(
        BusinessRuleId $id,
        string $name,
        string $triggerEvent,
        RuleCondition $condition,
        RuleAction $action,
        int $priority = 0,
        bool $active = true,
    ): self {
        $name = self::normalizeName($name);
        $triggerEvent = self::normalizeTrigger($triggerEvent);
        self::guardPriority($priority);

        $rule = new self($id, $name, $triggerEvent, $condition, $action, $priority, $active);
        $rule->recordEvent(new BusinessRuleDefined(
            $id->toString(),
            $name,
            $triggerEvent,
            $condition->toArray(),
            $action->toArray(),
            $priority,
            $active,
        ));

        return $rule;
    }

    /**
     * Reconstituye una regla desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        BusinessRuleId $id,
        string $name,
        string $triggerEvent,
        RuleCondition $condition,
        RuleAction $action,
        int $priority,
        bool $active,
    ): self {
        return new self($id, $name, $triggerEvent, $condition, $action, $priority, $active);
    }

    /**
     * Edita la definición (nombre, disparador, condición, acción y prioridad). No toca `active`
     * (eso es activate/deactivate).
     */
    public function update(
        string $name,
        string $triggerEvent,
        RuleCondition $condition,
        RuleAction $action,
        int $priority,
    ): void {
        $this->name = self::normalizeName($name);
        $this->triggerEvent = self::normalizeTrigger($triggerEvent);
        self::guardPriority($priority);
        $this->condition = $condition;
        $this->action = $action;
        $this->priority = $priority;

        $this->recordEvent(new BusinessRuleUpdated(
            $this->id->toString(),
            $this->name,
            $this->triggerEvent,
            $condition->toArray(),
            $action->toArray(),
            $priority,
        ));
    }

    /**
     * Activa la regla (entra en evaluación). Idempotente.
     */
    public function activate(): void
    {
        if ($this->active) {
            return;
        }

        $this->active = true;
        $this->recordEvent(new BusinessRuleActivated($this->id->toString()));
    }

    /**
     * Desactiva la regla (deja de evaluarse). Idempotente.
     */
    public function deactivate(): void
    {
        if (!$this->active) {
            return;
        }

        $this->active = false;
        $this->recordEvent(new BusinessRuleDeactivated($this->id->toString()));
    }

    /**
     * Graba el hecho de la eliminación (el borrado físico lo hace el repositorio).
     */
    public function markDeleted(): void
    {
        $this->recordEvent(new BusinessRuleDeleted($this->id->toString()));
    }

    public function id(): BusinessRuleId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function triggerEvent(): string
    {
        return $this->triggerEvent;
    }

    public function condition(): RuleCondition
    {
        return $this->condition;
    }

    public function action(): RuleAction
    {
        return $this->action;
    }

    public function priority(): int
    {
        return $this->priority;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw RulesException::emptyName();
        }

        return $name;
    }

    private static function normalizeTrigger(string $triggerEvent): string
    {
        $triggerEvent = trim($triggerEvent);
        if ($triggerEvent === '') {
            throw RulesException::emptyTriggerEvent();
        }

        return $triggerEvent;
    }

    private static function guardPriority(int $priority): void
    {
        if ($priority < 0) {
            throw RulesException::negativePriority();
        }
    }
}
