<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Mapper\BondedEntryMapper;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;

/**
 * Implementación Eloquent del repositorio de entradas en depósito transitorio. `save` es un upsert por
 * id (cabecera + líneas/documentos JSONB). `nextReference` arma el correlativo humano legible
 * `BOND-000123` (nunca el UUID).
 */
final readonly class EloquentBondedEntryRepository implements BondedEntryRepository
{
    /** Prefijo de la referencia humana de la entrada. */
    private const REFERENCE_PREFIX = 'BOND-';

    /** Cantidad de dígitos del correlativo (relleno con ceros a la izquierda). */
    private const REFERENCE_PAD = 6;

    /** Secuencia Postgres que da el correlativo de forma atómica (I-036/I-037). */
    private const SEQUENCE = 'customs_bonded_entry_ref_seq';

    public function __construct(
        private BondedEntryMapper $mapper = new BondedEntryMapper,
    ) {}

    public function nextIdentity(): BondedEntryId
    {
        return BondedEntryId::generate();
    }

    public function nextReference(): string
    {
        // ATÓMICO y sin full scan (I-036/I-037): en Postgres toma el correlativo de una secuencia (nextval no
        // compite ni colisiona entre altas simultáneas). Fuera de Postgres cae al cálculo MAX+1 en SQL.
        $connection = DB::connection();
        if ($connection->getDriverName() === 'pgsql') {
            /** @var object{n: int|string}|null $row */
            $row = $connection->selectOne('select nextval(?) as n', [self::SEQUENCE]);
            if ($row !== null) {
                return self::format((int) $row->n);
            }
        }

        // Fallback portable (solo fuera de Postgres, p. ej. SQLite en pruebas aisladas): MAX+1 en PHP. La
        // columna `reference` es UNIQUE: si dos altas compiten, la restricción las atrapa.
        $max = 0;
        foreach (BondedEntryRecord::query()->where('reference', 'like', self::REFERENCE_PREFIX.'%')->pluck('reference') as $reference) {
            $suffix = (int) substr((string) $reference, strlen(self::REFERENCE_PREFIX));
            if ($suffix > $max) {
                $max = $suffix;
            }
        }

        return self::format($max + 1);
    }

    private static function format(int $suffix): string
    {
        return self::REFERENCE_PREFIX.str_pad((string) $suffix, self::REFERENCE_PAD, '0', STR_PAD_LEFT);
    }

    public function save(BondedEntry $entry): void
    {
        $row = $this->mapper->toRow($entry);
        BondedEntryRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(BondedEntryId $id): ?BondedEntry
    {
        $record = BondedEntryRecord::query()->find($id->toString());

        return $record instanceof BondedEntryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function findByReference(string $reference): ?BondedEntry
    {
        $reference = trim($reference);
        if ($reference === '') {
            return null;
        }

        $record = BondedEntryRecord::query()->where('reference', $reference)->first();

        return $record instanceof BondedEntryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function existsForPurchaseOrderId(string $purchaseOrderId): bool
    {
        $purchaseOrderId = trim($purchaseOrderId);
        if ($purchaseOrderId === '') {
            return false;
        }

        return BondedEntryRecord::query()
            ->where('purchase_order_id', $purchaseOrderId)
            ->exists();
    }

    public function existsForIdempotencyKey(string $idempotencyKey): bool
    {
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '') {
            return false;
        }

        return BondedEntryRecord::query()
            ->where('idempotency_key', $idempotencyKey)
            ->exists();
    }

    public function paginate(
        ?string $status,
        ?string $bondedNodeId,
        ?string $supplierId,
        ?string $q,
        int $page,
        int $perPage,
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));

        $query = BondedEntryRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }
        if ($bondedNodeId !== null && $bondedNodeId !== '') {
            $query->where('bonded_node_id', $bondedNodeId);
        }
        if ($supplierId !== null && $supplierId !== '') {
            $query->where('supplier_id', $supplierId);
        }
        if ($q !== null && trim($q) !== '') {
            $term = '%'.trim($q).'%';
            $query->where(function (Builder $builder) use ($term): void {
                $builder->where('reference', 'like', $term)
                    ->orWhere('dui_number', 'like', $term)
                    ->orWhere('foreign_supplier_name', 'like', $term);
            });
        }

        $total = (clone $query)->count();

        $records = $query
            ->orderByDesc('reference')
            ->forPage($page, $perPage)
            ->get();

        return ['items' => $this->mapMany($records), 'total' => $total];
    }

    public function all(): array
    {
        return $this->mapMany(BondedEntryRecord::query()->orderByDesc('reference')->get());
    }

    public function filter(?string $status, ?string $bondedNodeId, ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->filtered($status, $bondedNodeId)->orderByDesc('reference');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $this->mapMany($query->get());
    }

    public function countFilter(?string $status, ?string $bondedNodeId): int
    {
        return $this->filtered($status, $bondedNodeId)->count();
    }

    /**
     * Query builder con los filtros comunes de `filter`/`countFilter` (sin orden ni recorte).
     *
     * @return Builder<BondedEntryRecord>
     */
    private function filtered(?string $status, ?string $bondedNodeId): Builder
    {
        $query = BondedEntryRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }
        if ($bondedNodeId !== null && $bondedNodeId !== '') {
            $query->where('bonded_node_id', $bondedNodeId);
        }

        return $query;
    }

    public function inBond(): array
    {
        return $this->mapMany(
            BondedEntryRecord::query()
                ->where('status', BondedEntryStatus::InBond->value)
                ->orderBy('deadline')
                ->get(),
        );
    }

    /**
     * @param  Collection<int, BondedEntryRecord> $records
     * @return list<BondedEntry>
     */
    private function mapMany(Collection $records): array
    {
        return array_values($records
            ->map(fn (BondedEntryRecord $record): BondedEntry => $this->mapper->toDomain($record))
            ->all());
    }
}
