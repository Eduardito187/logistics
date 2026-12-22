<?php

declare(strict_types=1);

namespace Logistics\Outbox\Domain\Contract;

/**
 * Puerto de LECTURA del event log de negocio: el timeline inmutable de UNA entidad leído del outbox,
 * filtrando por `(aggregate_type, aggregate_id)` y ordenado cronológicamente.
 *
 * Es un puerto NUEVO, separado de OutboxReader (panel operativo del outbox) y de OutboxStore (lado
 * escritura/relay): el event log solo observa y nunca toca el lease ni el pull. La implementación vive en
 * Infrastructure (Eloquent/PostgreSQL) y se apoya en el índice compuesto
 * `(aggregate_type, aggregate_id, created_at)`.
 *
 * Devuelve filas PRIMITIVAS (payload ya casteado a array): el handler las proyecta a ReadModel. El dominio
 * y la aplicación hablan solo con esta interfaz.
 */
interface OutboxEventLogReader
{
    /**
     * Página del timeline de la entidad, en orden cronológico ASCENDENTE (más antiguo primero).
     *
     * @return list<array{event_id: string, event_name: string, payload: array<string, mixed>, status: string, created_at: string, dispatched_at: string|null}>
     */
    public function timeline(string $aggregateType, string $aggregateId, int $limit, int $offset): array;

    /**
     * Cuántos hechos tiene la entidad en total (para la paginación).
     */
    public function countTimeline(string $aggregateType, string $aggregateId): int;
}
