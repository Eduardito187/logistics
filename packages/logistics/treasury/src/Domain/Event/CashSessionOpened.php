<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se abrió una sesión de caja (COD) para un actor en una jornada: a partir de aquí acumula los cobros del
 * día. Hecho interno de tesorería; hoy no tiene reactores aguas abajo.
 */
final readonly class CashSessionOpened extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $actorId,
        public string $sessionDate,
        public string $currency,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'treasury.cash_session_opened';
    }

    /**
     * @return array{cash_session_id: string, actor_id: string, session_date: string, currency: string}
     */
    public function payload(): array
    {
        return [
            'cash_session_id' => $this->aggregateId,
            'actor_id' => $this->actorId,
            'session_date' => $this->sessionDate,
            'currency' => $this->currency,
        ];
    }
}
