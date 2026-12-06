<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\CycleCountRepository;
use Logistics\Warehouse\Domain\Model\CycleCount;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\CycleCountMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseCycleCountRecord;

/**
 * Implementación Eloquent del repositorio de conteos cíclicos (lado de escritura). El historial es
 * append-only: `save` da de alta (upsert por id, pero nunca se reescribe un conteo pasado).
 */
final readonly class EloquentCycleCountRepository implements CycleCountRepository
{
    public function __construct(
        private CycleCountMapper $mapper = new CycleCountMapper,
    ) {}

    public function nextIdentity(): CycleCountId
    {
        return CycleCountId::generate();
    }

    public function save(CycleCount $cycleCount): void
    {
        $row = $this->mapper->toRow($cycleCount);
        WarehouseCycleCountRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(CycleCountId $id): ?CycleCount
    {
        $record = WarehouseCycleCountRecord::query()->find($id->toString());

        return $record instanceof WarehouseCycleCountRecord ? $this->mapper->toDomain($record) : null;
    }
}
