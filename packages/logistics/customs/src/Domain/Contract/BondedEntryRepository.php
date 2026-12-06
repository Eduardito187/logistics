<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Contract;

use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;

/**
 * Puerto de persistencia de entradas en depósito transitorio. La implementación vive en Infrastructure.
 */
interface BondedEntryRepository
{
    public function nextIdentity(): BondedEntryId;

    /**
     * Reserva la próxima referencia humana correlativa (`BOND-000123`). Nunca es el UUID.
     */
    public function nextReference(): string;

    /**
     * Upsert de la entrada por id (la cabecera y sus líneas/documentos JSONB).
     */
    public function save(BondedEntry $entry): void;

    public function findById(BondedEntryId $id): ?BondedEntry;

    /**
     * @return list<BondedEntry>
     */
    public function all(): array;

    /**
     * Lista entradas con filtros opcionales por estado y/o nodo de depósito.
     *
     * @return list<BondedEntry>
     */
    public function filter(?string $status, ?string $bondedNodeId): array;

    /**
     * Todas las entradas que siguen en depósito (`in_bond`). Para el barrido de plazos.
     *
     * @return list<BondedEntry>
     */
    public function inBond(): array;
}
