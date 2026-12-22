<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se eliminó una regla. Inerte para el resto de la plataforma (prefijo `rules.` sin reactor).
 */
final readonly class BusinessRuleDeleted extends BaseDomainEvent
{
    public function eventName(): string
    {
        return 'rules.business_rule_deleted';
    }

    public function payload(): array
    {
        return [];
    }
}
