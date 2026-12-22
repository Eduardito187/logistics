<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\EventLog;

/**
 * Una entrada del event log de una entidad: un hecho de dominio del outbox, en forma plana y primitiva
 * lista para serializar. Inmutable. Si se cachea, se cachea su toArray() (regla CLAUDE.md #7).
 *
 * `eventName` es el nombre técnico del evento; `eventLabel` su etiqueta legible en inglés. `payloadSummary`
 * es un resumen de una línea del payload (no el jsonb completo): el detalle vive en el panel del outbox.
 */
final readonly class EntityTimelineEntry
{
    public function __construct(
        public string $eventId,
        public string $eventName,
        public string $eventLabel,
        public string $payloadSummary,
        public string $status,
        public string $createdAt,
        public ?string $dispatchedAt,
    ) {}

    /**
     * @return array{event_id: string, event_name: string, event_label: string, payload_summary: string, status: string, created_at: string, dispatched_at: string|null}
     */
    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'event_name' => $this->eventName,
            'event_label' => $this->eventLabel,
            'payload_summary' => $this->payloadSummary,
            'status' => $this->status,
            'created_at' => $this->createdAt,
            'dispatched_at' => $this->dispatchedAt,
        ];
    }
}
