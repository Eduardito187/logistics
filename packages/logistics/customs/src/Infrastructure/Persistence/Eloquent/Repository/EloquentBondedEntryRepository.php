<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Collection;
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

    public function __construct(
        private BondedEntryMapper $mapper = new BondedEntryMapper,
    ) {}

    public function nextIdentity(): BondedEntryId
    {
        return BondedEntryId::generate();
    }

    public function nextReference(): string
    {
        // Correlativo legible y determinista: toma el máximo sufijo numérico existente y suma 1. La
        // referencia es única (columna `reference` UNIQUE); si dos altas compiten, la restricción la atrapa.
        $max = 0;
        $references = BondedEntryRecord::query()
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

    public function all(): array
    {
        return $this->mapMany(BondedEntryRecord::query()->orderByDesc('reference')->get());
    }

    public function filter(?string $status, ?string $bondedNodeId): array
    {
        $query = BondedEntryRecord::query();
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }
        if ($bondedNodeId !== null && $bondedNodeId !== '') {
            $query->where('bonded_node_id', $bondedNodeId);
        }

        return $this->mapMany($query->orderByDesc('reference')->get());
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
