<?php

declare(strict_types=1);

namespace Logistics\Outbox\Domain\Contract;

use DateTimeImmutable;

/**
 * Puerto del watchdog de self-healing (B5): detecta y re-disponibiliza mensajes ATASCADOS.
 *
 * Un mensaje atascado es uno DESPACHABLE (pending/failed) que NO fue despachado y cuyo `availableAt`
 * quedó en el pasado por más de un margen generoso. En este outbox el "lease" se materializa corriendo
 * `availableAt` hacia el futuro al tomar el lote (ver EloquentOutboxStore::pullBatch); por eso, un
 * mensaje cuyo `availableAt` lleva mucho rato vencido (≤ umbral) estuvo elegible y nadie lo drenó: su
 * worker lo leaseó y murió, o el backlog no avanza. El margen (`stuck_after_seconds`) garantiza que un
 * mensaje realmente EN VUELO —recién leaseado, con `availableAt` en el futuro— nunca se tome por error.
 *
 * El redrive NUNCA toca estados terminales (dispatched/dead_lettered), NUNCA borra, y preserva
 * `attempts`/`status` para respetar el backoff y la progresión a dead-letter: solo re-disponibiliza
 * (vuelve a poner `availableAt` en "ahora"). La idempotencia del despacho por `event_id` protege de
 * cualquier doble efecto, y el margen de lease evita reencolar algo que de verdad está en vuelo.
 */
interface StuckMessageGateway
{
    /**
     * Cuenta los mensajes atascados: despachables, sin despachar, con `availableAt` <= $threshold.
     *
     * @param DateTimeImmutable $threshold Momento límite (típicamente now - stuck_after_seconds).
     */
    public function countStuck(DateTimeImmutable $threshold): int;

    /**
     * Re-disponibiliza hasta $limit mensajes atascados: pone su `availableAt` en $now para que el pump
     * los tome en la próxima corrida. Toma los candidatos con FOR UPDATE SKIP LOCKED (seguro de correr
     * en paralelo con el pump y con otros watchdogs) y preserva `status`/`attempts`. Devuelve cuántos
     * se re-disponibilizaron.
     *
     * @param DateTimeImmutable $threshold Momento límite para considerar un mensaje atascado.
     * @param DateTimeImmutable $now       Nuevo `availableAt` de los mensajes re-disponibilizados.
     * @param int               $limit     Máximo de filas a tomar por corrida (lote acotado).
     */
    public function redriveStuck(DateTimeImmutable $threshold, DateTimeImmutable $now, int $limit): int;
}
