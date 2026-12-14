<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Mapper\SupplierMapper;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;

/**
 * Implementación Eloquent del repositorio de proveedores. `save` es un upsert por id.
 */
final readonly class EloquentSupplierRepository implements SupplierRepository
{
    public function __construct(
        private SupplierMapper $mapper = new SupplierMapper,
    ) {}

    public function nextIdentity(): SupplierId
    {
        return SupplierId::generate();
    }

    public function save(Supplier $supplier): void
    {
        $row = $this->mapper->toRow($supplier);
        SupplierRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(SupplierId $id): ?Supplier
    {
        $record = SupplierRecord::query()->find($id->toString());

        return $record instanceof SupplierRecord ? $this->mapper->toDomain($record) : null;
    }

    public function all(): array
    {
        return array_values(SupplierRecord::query()
            ->orderBy('legal_name')
            ->get()
            ->map(fn (SupplierRecord $record): Supplier => $this->mapper->toDomain($record))
            ->all());
    }

    public function filter(?string $status, ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->filtered($status)->orderBy('legal_name');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return array_values($query
            ->get()
            ->map(fn (SupplierRecord $record): Supplier => $this->mapper->toDomain($record))
            ->all());
    }

    public function countFilter(?string $status): int
    {
        return $this->filtered($status)->count();
    }

    /**
     * Query builder con el filtro común de `filter`/`countFilter` (sin orden ni recorte).
     *
     * @return Builder<SupplierRecord>
     */
    private function filtered(?string $status): Builder
    {
        $query = SupplierRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }
}
