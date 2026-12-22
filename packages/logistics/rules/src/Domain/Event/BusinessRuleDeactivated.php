<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se desactivó una regla (deja de evaluarse). Inerte para el resto de la plataforma (prefijo `rules.`).
 */
final readonly class BusinessRuleDeactivated extends BaseDomainEvent
{
    public function eventName(): string
    {
        return 'rules.business_rule_deactivated';
    }

    public function payload(): array
    {
        return [];
    }
}
