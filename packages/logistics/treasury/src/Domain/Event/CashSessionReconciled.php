<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La sesión de caja (COD) de un actor se CONCILIÓ: la oficina declaró el efectivo contado y quedó la
 * diferencia (variance = declarado − cobrado) contra lo acumulado de la jornada. Terminal.
 *
 * Hecho interno de tesorería (hoy sin reactores): deja el rastro de quién concilió y con qué diferencia.
 */
final readonly class CashSessionReconciled extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $actorId,
        public string $sessionDate,
        public int $declaredCents,
        public int $collectedCents,
        public int $varianceCents,
        public string $currency,
        public string $reconciledBy,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'treasury.cash_session_reconciled';
    }

    /**
     * @return array{cash_session_id: string, actor_id: string, session_date: string, declared_cents: int, collected_cents: int, variance_cents: int, currency: string, reconciled_by: string}
     */
    public function payload(): array
    {
        return [
            'cash_session_id' => $this->aggregateId,
            'actor_id' => $this->actorId,
            'session_date' => $this->sessionDate,
            'declared_cents' => $this->declaredCents,
            'collected_cents' => $this->collectedCents,
            'variance_cents' => $this->varianceCents,
            'currency' => $this->currency,
            'reconciled_by' => $this->reconciledBy,
        ];
    }
}
