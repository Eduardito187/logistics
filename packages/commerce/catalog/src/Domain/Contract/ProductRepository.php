<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\Contract;

use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\ProductId;
use Commerce\Catalog\Domain\ValueObject\ProductStatus;
use Commerce\Catalog\Domain\ValueObject\Sku;

/**
 * Puerto de persistencia de productos. La implementación vive en Infrastructure.
 */
interface ProductRepository
{
    public function nextIdentity(): ProductId;

    /**
     * Upsert del producto por id (incluye sus variantes y medios).
     */
    public function save(Product $product): void;

    public function findById(ProductId $id): ?Product;

    /**
     * Impura a propósito: el producto puede crearse (DraftProduct) entre dos llamadas, así que el resultado
     * puede pasar de null a no-null sin que cambie el argumento (p. ej. el backfill lo consulta tras darlo de
     * alta para publicarlo).
     *
     * @phpstan-impure
     */
    public function findByCanonicalSku(Sku $sku): ?Product;

    /**
     * @return list<Product>
     */
    public function all(): array;

    /**
     * @return list<Product>
     */
    public function listByStatus(ProductStatus $status): array;

    /**
     * Página de productos (opcionalmente filtrados por estado) con el recorte bajado a SQL (LIMIT/OFFSET).
     * Se usa al paginar (E-02): evita materializar toda la tabla en memoria.
     *
     * @return list<Product>
     */
    public function filter(?ProductStatus $status, ?int $limit = null, ?int $offset = null): array;

    /**
     * Total de productos que cumplen el filtro (COUNT(*) con el MISMO WHERE que `filter`), para armar la
     * meta de paginación sin recorrer toda la tabla.
     */
    public function countFilter(?ProductStatus $status): int;
}
