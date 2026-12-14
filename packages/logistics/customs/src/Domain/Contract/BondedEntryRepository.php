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
     * Busca una entrada por su referencia humana de negocio (`BOND-000123`), no por UUID (I-033/I-058).
     */
    public function findByReference(string $reference): ?BondedEntry;

    /**
     * ¿Ya existe alguna entrada abierta para esta OC de importación? Clave de idempotencia (I-040/I-081):
     * el evento que abre la entrada se reentrega at-least-once; esto evita abrir dos por la misma OC.
     */
    public function existsForPurchaseOrderId(string $purchaseOrderId): bool;

    /**
     * ¿Ya existe una entrada con esta clave de idempotencia (I-023)? Evita duplicar el registro ante re-POST
     * o reentregas, incluso sin OC de procurement.
     */
    public function existsForIdempotencyKey(string $idempotencyKey): bool;

    /**
     * Lista PAGINADA y filtrada en SQL (I-030): no carga toda la tabla en memoria. `q` busca por referencia,
     * número de DUI o proveedor. Devuelve la página de entradas y el total de coincidencias.
     *
     * @return array{items: list<BondedEntry>, total: int}
     */
    public function paginate(
        ?string $status,
        ?string $bondedNodeId,
        ?string $supplierId,
        ?string $q,
        int $page,
        int $perPage,
    ): array;

    /**
     * @return list<BondedEntry>
     */
    public function all(): array;

    /**
     * Lista entradas con filtros opcionales por estado y/o nodo de depósito.
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar, para no
     * materializar toda la tabla en memoria.
     *
     * @return list<BondedEntry>
     */
    public function filter(?string $status, ?string $bondedNodeId, ?int $limit = null, ?int $offset = null): array;

    /**
     * Cuenta las entradas que cumplen los MISMOS filtros que `filter`, para el total de la paginación.
     */
    public function countFilter(?string $status, ?string $bondedNodeId): int;

    /**
     * Todas las entradas que siguen en depósito (`in_bond`). Para el barrido de plazos.
     *
     * @return list<BondedEntry>
     */
    public function inBond(): array;
}
