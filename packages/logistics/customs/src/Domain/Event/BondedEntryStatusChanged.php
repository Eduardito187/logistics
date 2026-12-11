<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Transición genérica de estado del trámite aduanero (I-008): aforo, pago de tributos y demás pasos del
 * ciclo de vida que no tienen un evento semántico propio. Lleva el estado origen y destino y el actor.
 */
final readonly class BondedEntryStatusChanged extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $fromStatus,
        public string $toStatus,
        public ?string $actorUserId = null,
        public ?string $actorDeviceId = null,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'customs.bonded_entry_status_changed';
    }

    public function payload(): array
    {
        return [
            'reference' => $this->reference,
            'from_status' => $this->fromStatus,
            'to_status' => $this->toStatus,
            'actor_user_id' => $this->actorUserId,
            'actor_device_id' => $this->actorDeviceId,
        ];
    }
}
