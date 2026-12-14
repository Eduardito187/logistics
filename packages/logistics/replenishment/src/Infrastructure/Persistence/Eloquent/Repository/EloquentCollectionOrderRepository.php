<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Mapper\CollectionOrderMapper;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;

/**
 * Implementación Eloquent del repositorio de órdenes de recojo multi-origen. `save` es un upsert por id
 * (cabecera + puntos JSONB). `nextReference` arma el correlativo humano legible `COL-000123` (nunca el
 * UUID).
 */
final readonly class EloquentCollectionOrderRepository implements CollectionOrderRepository
{
    /** Prefijo de la referencia humana de la orden. */
    private const REFERENCE_PREFIX = 'COL-';

    /** Cantidad de dígitos del correlativo (relleno con ceros a la izquierda). */
    private const REFERENCE_PAD = 6;

    public function __construct(
        private CollectionOrderMapper $mapper = new CollectionOrderMapper,
    ) {}

    public function nextIdentity(): CollectionOrderId
    {
        return CollectionOrderId::generate();
    }

    public function nextReference(): string
    {
        // Correlativo legible y determinista: toma el máximo sufijo numérico existente y suma 1. La
        // referencia es única (columna `reference` UNIQUE); si dos altas compiten, la restricción la atrapa.
        $max = 0;
        $references = CollectionOrderRecord::query()
            ->where('reference', 'like', self::REFERENCE_PREFIX.'%')
            ->pluck('reference');

        foreach ($references as $reference) {
            $suffix = (int) substr((string) $reference, strlen(self::REFERENCE_PREFIX));
            if ($suffix > $max) {
                $max = $suffix;
            }
        }

        return self::REFERENCE_PREFIX.str_pad((string) ($max + 1), self::REFERENCE_PAD, '0', STR_PAD_LEFT);
    }

    public function save(CollectionOrder $order): void
    {
        $row = $this->mapper->toRow($order);
        CollectionOrderRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(CollectionOrderId $id): ?CollectionOrder
    {
        $record = CollectionOrderRecord::query()->find($id->toString());

        return $record instanceof CollectionOrderRecord ? $this->mapper->toDomain($record) : null;
    }

    public function all(): array
    {
        return $this->mapMany(CollectionOrderRecord::query()->orderByDesc('reference')->get());
    }

    public function filter(?string $status, ?string $consolidationNodeId, ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->filtered($status, $consolidationNodeId)->orderByDesc('reference');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $this->mapMany($query->get());
    }

    public function countFilter(?string $status, ?string $consolidationNodeId): int
    {
        return $this->filtered($status, $consolidationNodeId)->count();
    }

    /**
     * Query builder con los filtros comunes de `filter`/`countFilter` (sin orden ni recorte).
     *
     * @return Builder<CollectionOrderRecord>
     */
    private function filtered(?string $status, ?string $consolidationNodeId): Builder
    {
        $query = CollectionOrderRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }
        if ($consolidationNodeId !== null && $consolidationNodeId !== '') {
            $query->where('consolidation_node_id', $consolidationNodeId);
        }

        return $query;
    }

    /**
     * @param  Collection<int, CollectionOrderRecord> $records
     * @return list<CollectionOrder>
     */
    private function mapMany(Collection $records): array
    {
        return array_values($records
            ->map(fn (CollectionOrderRecord $record): CollectionOrder => $this->mapper->toDomain($record))
            ->all());
    }
}
