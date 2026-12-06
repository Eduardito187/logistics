<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\ReadModel;

use Logistics\Treasury\Domain\Model\CashSession;

/**
 * Proyección de lectura de una sesión de caja (COD) para listados y API. Primitivos: no expone objetos de
 * dominio. Incluye el total cobrado (esperado), lo declarado, la diferencia (variance), el conteo de
 * cobros y el estado.
 *
 * El UUID (`id`) es técnico; en la UI la caja se muestra por actor + fecha.
 */
final readonly class CashSessionView
{
    /**
     * @param list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}> $entries
     */
    private function __construct(
        public string $id,
        public string $actorId,
        public string $sessionDate,
        public string $currency,
        public int $collectedCents,
        public int $entriesCount,
        public string $status,
        public ?int $declaredCents,
        public ?int $varianceCents,
        public ?string $reconciledBy,
        public ?string $reconciledAt,
        public array $entries,
    ) {}

    public static function fromDomain(CashSession $session): self
    {
        $reconciledAt = $session->reconciledAt();

        return new self(
            $session->id()->toString(),
            $session->actorId(),
            $session->sessionDate(),
            $session->collectedTotal()->currency,
            $session->collectedTotal()->cents,
            count($session->entries()),
            $session->status()->value,
            $session->declaredCents(),
            $session->varianceCents(),
            $session->reconciledBy(),
            $reconciledAt?->format(DATE_ATOM),
            $session->entries(),
        );
    }

    /**
     * @return array{id: string, actor_id: string, session_date: string, currency: string, collected_cents: int, entries_count: int, status: string, declared_cents: ?int, variance_cents: ?int, reconciled_by: ?string, reconciled_at: ?string, entries: list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actorId,
            'session_date' => $this->sessionDate,
            'currency' => $this->currency,
            'collected_cents' => $this->collectedCents,
            'entries_count' => $this->entriesCount,
            'status' => $this->status,
            'declared_cents' => $this->declaredCents,
            'variance_cents' => $this->varianceCents,
            'reconciled_by' => $this->reconciledBy,
            'reconciled_at' => $this->reconciledAt,
            'entries' => $this->entries,
        ];
    }
}
