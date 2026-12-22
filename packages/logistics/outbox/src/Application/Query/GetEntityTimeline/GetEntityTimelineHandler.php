<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\Query\GetEntityTimeline;

use Logistics\Outbox\Application\EventLog\EntityTimelineEntry;
use Logistics\Outbox\Application\EventLog\EntityTimelineView;
use Logistics\Outbox\Application\EventLog\EventNameLabeler;
use Logistics\Outbox\Domain\Contract\OutboxEventLogReader;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Compone el event log de una entidad: lee las filas crudas del outbox por el puerto de lectura y las
 * proyecta a EntityTimelineEntry (etiqueta legible del evento + resumen del payload), paginadas.
 *
 * El timeline es de SOLO lectura: no toca el relay, el pump ni el store de escritura.
 *
 * @implements QueryHandler<GetEntityTimelineQuery, EntityTimelineView>
 */
final readonly class GetEntityTimelineHandler implements QueryHandler
{
    /** Resumen del payload acotado a esta longitud (una línea legible, no el jsonb completo). */
    private const SUMMARY_MAX_LENGTH = 160;

    public function __construct(
        private OutboxEventLogReader $reader,
        private EventNameLabeler $labeler,
    ) {}

    public function handle(Query $query): EntityTimelineView
    {
        assert($query instanceof GetEntityTimelineQuery);

        $aggregateType = trim($query->aggregateType);
        $aggregateId = trim($query->aggregateId);
        $page = max(1, $query->page);
        $perPage = max(1, min(200, $query->perPage));
        $offset = ($page - 1) * $perPage;

        // Entidad sin identificar: timeline vacío (sin tocar la base).
        if ($aggregateType === '' || $aggregateId === '') {
            return new EntityTimelineView($aggregateType, $aggregateId, [], 0, $page, $perPage);
        }

        $entries = array_map(
            fn (array $row): EntityTimelineEntry => $this->toEntry($row),
            $this->reader->timeline($aggregateType, $aggregateId, $perPage, $offset),
        );

        return new EntityTimelineView(
            $aggregateType,
            $aggregateId,
            $entries,
            $this->reader->countTimeline($aggregateType, $aggregateId),
            $page,
            $perPage,
        );
    }

    /**
     * Proyecta una fila cruda del outbox a una entrada del timeline.
     *
     * @param array{event_id: string, event_name: string, payload: array<string, mixed>, status: string, created_at: string, dispatched_at: string|null} $row
     */
    private function toEntry(array $row): EntityTimelineEntry
    {
        return new EntityTimelineEntry(
            $row['event_id'],
            $row['event_name'],
            $this->labeler->label($row['event_name']),
            $this->summarizePayload($row['payload']),
            $row['status'],
            $row['created_at'],
            $row['dispatched_at'],
        );
    }

    /**
     * Resumen de una línea del payload: pares `clave: valor` de los valores escalares de primer nivel,
     * acotado en longitud. Los valores no escalares (arrays/objetos anidados) se marcan como "…" para no
     * volcar el jsonb entero — el detalle completo vive en el panel del outbox.
     *
     * @param array<string, mixed> $payload
     */
    private function summarizePayload(array $payload): string
    {
        if ($payload === []) {
            return '';
        }

        $parts = [];
        foreach ($payload as $key => $value) {
            $parts[] = $key.': '.$this->stringifyValue($value);
        }

        $summary = implode(' · ', $parts);
        if (mb_strlen($summary) > self::SUMMARY_MAX_LENGTH) {
            $summary = mb_substr($summary, 0, self::SUMMARY_MAX_LENGTH - 1).'…';
        }

        return $summary;
    }

    /**
     * Representa un valor escalar del payload como texto corto; lo compuesto se colapsa a "…".
     */
    private function stringifyValue(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_int($value), is_float($value) => (string) $value,
            is_string($value) => $value,
            default => '…',
        };
    }
}
