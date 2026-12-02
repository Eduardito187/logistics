<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\ProductBarcodeRepository;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\ProductBarcodeMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;

/**
 * Implementación Eloquent del repositorio del mapeo código de barras → SKU (lado de escritura). `save` es
 * un upsert por id.
 */
final readonly class EloquentProductBarcodeRepository implements ProductBarcodeRepository
{
    public function __construct(
        private ProductBarcodeMapper $mapper = new ProductBarcodeMapper,
    ) {}

    public function nextIdentity(): ProductBarcodeId
    {
        return ProductBarcodeId::generate();
    }

    public function save(ProductBarcode $barcode): void
    {
        $row = $this->mapper->toRow($barcode);
        WarehouseProductBarcodeRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findByBarcode(string $barcode): ?ProductBarcode
    {
        $record = WarehouseProductBarcodeRecord::query()
            ->where('barcode', ProductBarcode::normalizeBarcode($barcode))
            ->first();

        return $record instanceof WarehouseProductBarcodeRecord ? $this->mapper->toDomain($record) : null;
    }
}
