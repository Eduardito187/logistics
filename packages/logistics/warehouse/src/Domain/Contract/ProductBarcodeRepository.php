<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;

/**
 * Puerto de persistencia del mapeo código de barras → SKU (lado de ESCRITURA). La implementación vive en
 * Infrastructure.
 */
interface ProductBarcodeRepository
{
    public function nextIdentity(): ProductBarcodeId;

    /**
     * Upsert del mapeo por id.
     */
    public function save(ProductBarcode $barcode): void;

    /**
     * El mapeo de un código (clave natural ya normalizada), o null si ese código no está registrado.
     */
    public function findByBarcode(string $barcode): ?ProductBarcode;
}
