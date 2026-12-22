<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\EventLog;

/**
 * Event log de UNA entidad: la lista cronológica de sus hechos de dominio (del outbox) más los metadatos de
 * paginación. Es el ReadModel que devuelve GetEntityTimeline.
 *
 * Forma primitiva (envelope data + meta) lista para la API o el admin. `aggregateType` + `aggregateId`
 * identifican la entidad consultada. Las entradas vienen en orden cronológico ASCENDENTE (del hecho más
 * antiguo al más reciente), como corresponde a una línea de tiempo de soporte/compliance.
 */
final readonly class EntityTimelineView
{
    /**
     * @param list<EntityTimelineEntry> $entries
     */
    public function __construct(
        public string $aggregateType,
        public string $aggregateId,
        public array $entries,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}

    public function lastPage(): int
    {
        return $this->perPage > 0 ? max(1, (int) ceil($this->total / $this->perPage)) : 1;
    }

    /**
     * @return array{aggregate_type: string, aggregate_id: string, data: list<array<string, mixed>>, meta: array{total: int, page: int, per_page: int, last_page: int}}
     */
    public function toArray(): array
    {
        return [
            'aggregate_type' => $this->aggregateType,
            'aggregate_id' => $this->aggregateId,
            'data' => array_map(static fn (EntityTimelineEntry $entry): array => $entry->toArray(), $this->entries),
            'meta' => [
                'total' => $this->total,
                'page' => $this->page,
                'per_page' => $this->perPage,
                'last_page' => $this->lastPage(),
            ],
        ];
    }
}
