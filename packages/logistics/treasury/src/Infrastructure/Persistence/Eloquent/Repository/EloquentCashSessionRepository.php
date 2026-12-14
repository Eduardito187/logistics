<?php

declare(strict_types=1);

namespace Logistics\Treasury\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;
use Logistics\Treasury\Domain\ValueObject\CashSessionStatus;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Mapper\CashSessionMapper;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Implementación Eloquent del repositorio de sesiones de caja (COD). `save` es un upsert por id (cabecera
 * + cobros JSONB). La clave natural (`actor_id`, `session_date`) tiene índice único: una caja por actor y
 * día.
 */
final readonly class EloquentCashSessionRepository implements CashSessionRepository
{
    public function __construct(
        private CashSessionMapper $mapper = new CashSessionMapper,
    ) {}

    public function nextIdentity(): CashSessionId
    {
        return CashSessionId::generate();
    }

    public function save(CashSession $session): void
    {
        $row = $this->mapper->toRow($session);
        CashSessionRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(CashSessionId $id): ?CashSession
    {
        $record = CashSessionRecord::query()->find($id->toString());

        return $record instanceof CashSessionRecord ? $this->mapper->toDomain($record) : null;
    }

    public function findOpenByActorAndDate(string $actorId, string $sessionDate): ?CashSession
    {
        $record = CashSessionRecord::query()
            ->where('actor_id', $actorId)
            ->whereDate('session_date', $sessionDate)
            ->where('status', CashSessionStatus::Open->value)
            ->first();

        return $record instanceof CashSessionRecord ? $this->mapper->toDomain($record) : null;
    }

    public function filter(?string $actorId, ?string $sessionDate, ?string $status, ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->filtered($actorId, $sessionDate, $status)
            ->orderByDesc('session_date')
            ->orderBy('actor_id');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $this->mapMany($query->get());
    }

    public function countFilter(?string $actorId, ?string $sessionDate, ?string $status): int
    {
        return $this->filtered($actorId, $sessionDate, $status)->count();
    }

    /**
     * Query builder con los filtros comunes de `filter`/`countFilter` (sin orden ni recorte).
     *
     * @return Builder<CashSessionRecord>
     */
    private function filtered(?string $actorId, ?string $sessionDate, ?string $status): Builder
    {
        $query = CashSessionRecord::query();
        if ($actorId !== null && $actorId !== '') {
            $query->where('actor_id', $actorId);
        }
        if ($sessionDate !== null && $sessionDate !== '') {
            $query->whereDate('session_date', $sessionDate);
        }
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }

    /**
     * @param  Collection<int, CashSessionRecord> $records
     * @return list<CashSession>
     */
    private function mapMany(Collection $records): array
    {
        return array_values($records
            ->map(fn (CashSessionRecord $record): CashSession => $this->mapper->toDomain($record))
            ->all());
    }
}
