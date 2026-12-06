<?php

declare(strict_types=1);

namespace Logistics\Treasury\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;
use Logistics\Treasury\Domain\ValueObject\CashSessionStatus;
use Logistics\Treasury\Domain\ValueObject\Money;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Traduce entre el agregado CashSession (dominio) y su fila Eloquent (cabecera + cobros JSONB).
 */
final class CashSessionMapper
{
    public function toDomain(CashSessionRecord $record): CashSession
    {
        $entries = [];
        foreach ($record->entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $shipmentId = $entry['shipment_id'] ?? null;
            $entries[] = [
                'delivery_id' => (string) ($entry['delivery_id'] ?? ''),
                'shipment_id' => is_scalar($shipmentId) && (string) $shipmentId !== '' ? (string) $shipmentId : null,
                'method' => (string) ($entry['method'] ?? ''),
                'amount_cents' => (int) ($entry['amount_cents'] ?? 0),
                'currency' => (string) ($entry['currency'] ?? $record->currency),
                'occurred_at' => (string) ($entry['occurred_at'] ?? ''),
            ];
        }

        return CashSession::reconstitute(
            CashSessionId::fromString($record->id),
            $record->actor_id,
            $record->session_date->format('Y-m-d'),
            Money::of($record->collected_cents, $record->currency),
            $entries,
            CashSessionStatus::fromLoose($record->status),
            $record->declared_cents,
            $record->variance_cents,
            $record->reconciled_by,
            $record->reconciled_at?->toDateTimeImmutable(),
        );
    }

    /**
     * @return array{id: string, actor_id: string, session_date: string, currency: string, collected_cents: int, entries: list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}>, status: string, declared_cents: ?int, variance_cents: ?int, reconciled_by: ?string, reconciled_at: ?string}
     */
    public function toRow(CashSession $session): array
    {
        $reconciledAt = $session->reconciledAt();

        return [
            'id' => $session->id()->toString(),
            'actor_id' => $session->actorId(),
            'session_date' => $session->sessionDate(),
            'currency' => $session->collectedTotal()->currency,
            'collected_cents' => $session->collectedTotal()->cents,
            'entries' => $session->entries(),
            'status' => $session->status()->value,
            'declared_cents' => $session->declaredCents(),
            'variance_cents' => $session->varianceCents(),
            'reconciled_by' => $session->reconciledBy(),
            'reconciled_at' => $reconciledAt?->format('Y-m-d H:i:sP'),
        ];
    }
}
