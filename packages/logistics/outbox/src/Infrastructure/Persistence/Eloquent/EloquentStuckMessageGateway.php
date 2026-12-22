<?php

declare(strict_types=1);

namespace Logistics\Outbox\Infrastructure\Persistence\Eloquent;

use DateTimeImmutable;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Builder;
use Logistics\Outbox\Domain\Contract\StuckMessageGateway;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;

/**
 * Implementación PostgreSQL del puerto del watchdog (B5) sobre Eloquent.
 *
 * Un candidato atascado es DESPACHABLE (pending/failed), SIN despachar (`dispatched_at` nulo) y con
 * `available_at` <= umbral (vencido hace rato). Los estados terminales quedan fuera por el filtro de
 * estado; los mensajes en vuelo quedan fuera porque su `available_at` está en el futuro (lease vigente).
 *
 * Concurrencia: `redriveStuck()` toma los candidatos con FOR UPDATE SKIP LOCKED dentro de una
 * transacción, igual que el pull del pump, para que watchdog y pump (y varios watchdogs) nunca tomen la
 * misma fila a la vez. No borra ni cambia `status`/`attempts`: solo corre `available_at` a "ahora".
 */
final readonly class EloquentStuckMessageGateway implements StuckMessageGateway
{
    /** Formato de timestamp con offset explícito (p. ej. +00:00), consistente con el resto del store. */
    private const TIMESTAMP_FORMAT = 'Y-m-d H:i:sP';

    public function __construct(
        private ConnectionResolverInterface $connections,
    ) {}

    public function countStuck(DateTimeImmutable $threshold): int
    {
        return $this->stuckQuery($threshold->format(self::TIMESTAMP_FORMAT))->count();
    }

    public function redriveStuck(DateTimeImmutable $threshold, DateTimeImmutable $now, int $limit): int
    {
        if ($limit < 1) {
            return 0;
        }

        $thresholdValue = $threshold->format(self::TIMESTAMP_FORMAT);
        $nowValue = $now->format(self::TIMESTAMP_FORMAT);

        $redriven = $this->connections->connection()->transaction(function () use ($thresholdValue, $nowValue, $limit): int {
            // Tomamos los candidatos con SKIP LOCKED: si el pump (u otro watchdog) ya tiene una fila
            // tomada, la salteamos en vez de esperar; así nunca re-disponibilizamos algo que se está
            // leaseando en paralelo. El orden por available_at prioriza a los más vencidos.
            /** @var list<string> $ids */
            $ids = OutboxMessageRecord::query()
                ->whereIn('status', $this->dispatchableValues())
                ->whereNull('dispatched_at')
                ->where('available_at', '<=', $thresholdValue)
                ->orderBy('available_at')
                ->limit($limit)
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return 0;
            }

            // Redrive: solo re-disponibilizamos (available_at = ahora). NO tocamos status/attempts para
            // respetar el backoff y la progresión a dead-letter; la idempotencia por event_id cubre el
            // despacho. No es destructivo: el mensaje simplemente vuelve a ser elegible para el pump.
            OutboxMessageRecord::query()
                ->whereIn('id', $ids)
                ->update(['available_at' => $nowValue]);

            return count($ids);
        });

        assert(is_int($redriven));

        return $redriven;
    }

    /**
     * Consulta base de candidatos atascados (sin lock): despachables, sin despachar, con available_at
     * vencido más allá del umbral.
     *
     * @return Builder<OutboxMessageRecord>
     */
    private function stuckQuery(string $thresholdValue): Builder
    {
        return OutboxMessageRecord::query()
            ->whereIn('status', $this->dispatchableValues())
            ->whereNull('dispatched_at')
            ->where('available_at', '<=', $thresholdValue);
    }

    /**
     * Valores de estado despachables (pending/failed) como strings para el whereIn.
     *
     * @return list<string>
     */
    private function dispatchableValues(): array
    {
        return array_map(
            static fn (OutboxStatus $status): string => $status->value,
            OutboxStatus::dispatchable(),
        );
    }
}
