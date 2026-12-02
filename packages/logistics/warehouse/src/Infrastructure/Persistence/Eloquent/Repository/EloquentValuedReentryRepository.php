<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\ValuedReentryRepository;
use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryStatus;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\ValuedReentryMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseValuedReentryRecord;

/**
 * Implementación Eloquent del repositorio de reingresos valorizados (lado de escritura). `save` es un upsert
 * por id.
 */
final readonly class EloquentValuedReentryRepository implements ValuedReentryRepository
{
    public function __construct(
        private ValuedReentryMapper $mapper = new ValuedReentryMapper,
    ) {}

    public function nextIdentity(): ValuedReentryId
    {
        return ValuedReentryId::generate();
    }

    public function save(ValuedReentry $reentry): void
    {
        $row = $this->mapper->toRow($reentry);
        WarehouseValuedReentryRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(ValuedReentryId $id): ?ValuedReentry
    {
        $record = WarehouseValuedReentryRecord::query()->find($id->toString());

        return $record instanceof WarehouseValuedReentryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function existsForSource(string $sourceType, string $sourceReference, string $sku): bool
    {
        return WarehouseValuedReentryRecord::query()
            ->where('source_type', $sourceType)
            ->where('source_reference', $sourceReference)
            ->where('sku', trim($sku))
            ->exists();
    }

    public function findPendingByNodeAndPeriod(string $nodeId, string $periodStart, string $periodEnd): array
    {
        $records = WarehouseValuedReentryRecord::query()
            ->where('node_id', $nodeId)
            ->where('status', ValuedReentryStatus::Pending->value)
            // Rango por fecha (inclusivo); valores siempre como binding, nunca concatenados.
            ->whereRaw('occurred_at::date >= ?', [$periodStart])
            ->whereRaw('occurred_at::date <= ?', [$periodEnd])
            ->orderBy('occurred_at')
            ->get();

        return $records->map(fn (WarehouseValuedReentryRecord $r): ValuedReentry => $this->mapper->toDomain($r))->all();
    }
}
