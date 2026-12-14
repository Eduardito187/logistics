<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Mapper\PurchaseOrderMapper;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;

/**
 * Implementación Eloquent del repositorio de órdenes de compra. `save` es un upsert por id (cabecera +
 * líneas JSONB). `nextNumber` arma el correlativo humano legible `PO-000123` (nunca el UUID).
 */
final readonly class EloquentPurchaseOrderRepository implements PurchaseOrderRepository
{
    /** Prefijo del número humano de orden de compra. */
    private const NUMBER_PREFIX = 'PO-';

    /** Cantidad de dígitos del correlativo (relleno con ceros a la izquierda). */
    private const NUMBER_PAD = 6;

    public function __construct(
        private PurchaseOrderMapper $mapper = new PurchaseOrderMapper,
    ) {}

    public function nextIdentity(): PurchaseOrderId
    {
        return PurchaseOrderId::generate();
    }

    public function nextNumber(): string
    {
        // Correlativo legible y determinista: toma el máximo sufijo numérico existente y suma 1. El número
        // es único (columna `number` UNIQUE); si dos altas compiten, la restricción única lo atrapa.
        $max = 0;
        $numbers = PurchaseOrderRecord::query()
            ->where('number', 'like', self::NUMBER_PREFIX.'%')
            ->pluck('number');

        foreach ($numbers as $number) {
            $suffix = (int) substr((string) $number, strlen(self::NUMBER_PREFIX));
            if ($suffix > $max) {
                $max = $suffix;
            }
        }

        return self::NUMBER_PREFIX.str_pad((string) ($max + 1), self::NUMBER_PAD, '0', STR_PAD_LEFT);
    }

    public function save(PurchaseOrder $order): void
    {
        $row = $this->mapper->toRow($order);
        PurchaseOrderRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(PurchaseOrderId $id): ?PurchaseOrder
    {
        $record = PurchaseOrderRecord::query()->find($id->toString());

        return $record instanceof PurchaseOrderRecord ? $this->mapper->toDomain($record) : null;
    }

    public function all(): array
    {
        return $this->mapMany(PurchaseOrderRecord::query()->orderByDesc('number')->get());
    }

    public function filter(?string $status, ?string $supplierId, ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->filtered($status, $supplierId)->orderByDesc('number');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $this->mapMany($query->get());
    }

    public function countFilter(?string $status, ?string $supplierId): int
    {
        return $this->filtered($status, $supplierId)->count();
    }

    /**
     * Query builder con los filtros comunes de `filter`/`countFilter` (sin orden ni recorte).
     *
     * @return Builder<PurchaseOrderRecord>
     */
    private function filtered(?string $status, ?string $supplierId): Builder
    {
        $query = PurchaseOrderRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }
        if ($supplierId !== null && $supplierId !== '') {
            $query->where('supplier_id', $supplierId);
        }

        return $query;
    }

    /**
     * @param  Collection<int, PurchaseOrderRecord> $records
     * @return list<PurchaseOrder>
     */
    private function mapMany(Collection $records): array
    {
        return array_values($records
            ->map(fn (PurchaseOrderRecord $record): PurchaseOrder => $this->mapper->toDomain($record))
            ->all());
    }
}
