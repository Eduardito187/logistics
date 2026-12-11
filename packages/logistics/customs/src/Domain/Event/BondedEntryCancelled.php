<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se anuló una entrada en depósito transitorio (no se nacionalizó). Estado terminal.
 */
final readonly class BondedEntryCancelled extends BaseDomainEvent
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
        return 'customs.bonded_entry_cancelled';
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
