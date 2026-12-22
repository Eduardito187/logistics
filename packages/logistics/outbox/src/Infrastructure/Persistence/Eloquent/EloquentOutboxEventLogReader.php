<?php

declare(strict_types=1);

namespace Logistics\Outbox\Infrastructure\Persistence\Eloquent;

use Logistics\Outbox\Domain\Contract\OutboxEventLogReader;

/**
 * Lado de LECTURA del event log sobre Eloquent/PostgreSQL. Consulta simple (sin bloqueo ni lease): el panel
 * de soporte solo observa. Filtra por `(aggregate_type, aggregate_id)` y ordena por `created_at` ASCendente,
 * apoyándose en el índice compuesto `outbox_messages_entity_timeline_index`.
 *
 * Nunca toca el store de escritura, el pull del relay ni el watchdog.
 */
final readonly class EloquentOutboxEventLogReader implements OutboxEventLogReader
{
    public function timeline(string $aggregateType, string $aggregateId, int $limit, int $offset): array
    {
        $records = OutboxMessageRecord::query()
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->orderBy('created_at')
            ->orderBy('event_id')
            ->offset($offset)
            ->limit($limit)
            ->get(['event_id', 'event_name', 'payload', 'status', 'created_at', 'dispatched_at']);

        $rows = [];
        foreach ($records as $record) {
            /** @var array<string, mixed> $payload */
            $payload = is_array($record->payload) ? $record->payload : [];

            $rows[] = [
                'event_id' => (string) $record->event_id,
                'event_name' => (string) $record->event_name,
                'payload' => $payload,
                'status' => (string) $record->status,
                'created_at' => $record->created_at->format(DATE_ATOM),
                'dispatched_at' => $record->dispatched_at?->format(DATE_ATOM),
            ];
        }

        return $rows;
    }

    public function countTimeline(string $aggregateType, string $aggregateId): int
    {
        return OutboxMessageRecord::query()
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->count();
    }
}
