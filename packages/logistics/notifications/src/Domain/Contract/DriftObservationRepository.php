<?php

declare(strict_types=1);

namespace Logistics\Notifications\Domain\Contract;

/**
 * Puerta de persistencia del RESUMEN de divergencias de stock (drift) para el panel (B4). Es un read
 * model observacional: registra cada drift detectado (por nodo y día) con su clasificación accionable, y
 * expone consultas para el panel. No es un agregado de negocio (no ajusta stock); solo da visibilidad.
 */
interface DriftObservationRepository
{
    /**
     * Registra (upsert idempotente por nodo+día) una observación de drift. La reentrega at-least-once del
     * outbox y varias corridas del barrido el mismo día actualizan la misma fila, no la duplican.
     */
    public function record(
        string $nodeId,
        int $discrepancies,
        int $checkedSkus,
        float $ratio,
        bool $actionable,
        string $detectedAt,
    ): void;

    /**
     * Observaciones recientes para el panel, de la más reciente a la más antigua, paginadas (recorte en
     * SQL). Con `onlyActionable` devuelve solo las que requieren humano.
     *
     * @return list<array{node_id: string, discrepancies: int, checked_skus: int, ratio: float, actionable: bool, detected_at: string}>
     */
    public function recent(int $limit = 100, int $offset = 0, bool $onlyActionable = false): array;

    /**
     * Total de observaciones (para la paginación del panel). Con `onlyActionable`, solo las accionables.
     */
    public function count(bool $onlyActionable = false): int;
}
