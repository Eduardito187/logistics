<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Mapper\SupplyOrderMapper;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;

/**
 * Implementación Eloquent del repositorio de órdenes de abastecimiento. `save` es un upsert por id
 * (cabecera + líneas JSONB). `nextReference` arma el correlativo humano legible `REP-000123` (nunca el
 * UUID).
 */
final readonly class EloquentSupplyOrderRepository implements SupplyOrderRepository
{
    /** Prefijo de la referencia humana de la orden. */
    private const REFERENCE_PREFIX = 'REP-';

    /** Cantidad de dígitos del correlativo (relleno con ceros a la izquierda). */
    private const REFERENCE_PAD = 6;

    public function __construct(
        private SupplyOrderMapper $mapper = new SupplyOrderMapper,
    ) {}

    public function nextIdentity(): SupplyOrderId
    {
        return SupplyOrderId::generate();
    }

    public function nextReference(): string
    {
        // Correlativo legible y determinista: toma el máximo sufijo numérico existente y suma 1. La
        // referencia es única (columna `reference` UNIQUE); si dos altas compiten, la restricción la atrapa.
        $max = 0;
        $references = SupplyOrderRecord::query()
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

    public function save(SupplyOrder $order): void
    {
        $row = $this->mapper->toRow($order);
        SupplyOrderRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(SupplyOrderId $id): ?SupplyOrder
    {
        $record = SupplyOrderRecord::query()->find($id->toString());

        return $record instanceof SupplyOrderRecord ? $this->mapper->toDomain($record) : null;
    }

    public function all(): array
    {
        return $this->mapMany(SupplyOrderRecord::query()->orderByDesc('reference')->get());
    }

    public function filter(?string $status, ?string $originNodeId, ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->filtered($status, $originNodeId)->orderByDesc('reference');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $this->mapMany($query->get());
    }

    public function countFilter(?string $status, ?string $originNodeId): int
    {
        return $this->filtered($status, $originNodeId)->count();
    }

    public function openDraftSkusForDestinationOn(string $destinationNodeId, string $date): array
    {
        $rows = SupplyOrderRecord::query()
            ->where('destination_node_id', $destinationNodeId)
            ->where('status', 'draft')
            ->whereDate('created_at', $date)
            ->pluck('lines');

        $skus = [];
        foreach ($rows as $lines) {
            foreach (is_array($lines) ? $lines : [] as $line) {
                if (is_array($line) && isset($line['sku']) && is_string($line['sku'])) {
                    $skus[strtoupper(trim($line['sku']))] = true;
                }
            }
        }

        return array_keys($skus);
    }

    /**
     * Query builder con los filtros comunes de `filter`/`countFilter` (sin orden ni recorte).
     *
     * @return Builder<SupplyOrderRecord>
     */
    private function filtered(?string $status, ?string $originNodeId): Builder
    {
        $query = SupplyOrderRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }
        if ($originNodeId !== null && $originNodeId !== '') {
            $query->where('origin_node_id', $originNodeId);
        }

        return $query;
    }

    /**
     * @param  Collection<int, SupplyOrderRecord> $records
     * @return list<SupplyOrder>
     */
    private function mapMany(Collection $records): array
    {
        return array_values($records
            ->map(fn (SupplyOrderRecord $record): SupplyOrder => $this->mapper->toDomain($record))
            ->all());
    }
}
