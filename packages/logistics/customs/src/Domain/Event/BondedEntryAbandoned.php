<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Una entrada en depósito cayó en ABANDONO aduanero (I-009): venció el plazo del régimen sin nacionalizar.
 * Transición terminal `*_open → abandoned`.
 */
final readonly class BondedEntryAbandoned extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $reason,
        public ?string $actorUserId = null,
        public ?string $actorDeviceId = null,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'customs.bonded_entry_abandoned';
    }

    public function payload(): array
    {
        return [
            'reference' => $this->reference,
            'reason' => $this->reason,
            'actor_user_id' => $this->actorUserId,
            'actor_device_id' => $this->actorDeviceId,
        ];
    }
}
