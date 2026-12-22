<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se activó una regla (entra en evaluación). Inerte para el resto de la plataforma (prefijo `rules.`).
 */
final readonly class BusinessRuleActivated extends BaseDomainEvent
{
    public function eventName(): string
    {
        return 'rules.business_rule_activated';
    }

    public function payload(): array
    {
        return [];
    }
}
