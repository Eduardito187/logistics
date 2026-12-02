<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;

/**
 * Traduce entre el agregado ProductBarcode (dominio) y su fila Eloquent.
 */
final class ProductBarcodeMapper
{
    public function toDomain(WarehouseProductBarcodeRecord $record): ProductBarcode
    {
        return ProductBarcode::reconstitute(
            ProductBarcodeId::fromString($record->id),
            $record->barcode,
            $record->sku,
            $record->node_id,
        );
    }

    /**
     * Fila de la tabla `warehouse_product_barcodes`.
     *
     * @return array{id: string, barcode: string, sku: string, node_id: string|null}
     */
    public function toRow(ProductBarcode $barcode): array
    {
        return [
            'id' => $barcode->id()->toString(),
            'barcode' => $barcode->barcode(),
            'sku' => $barcode->sku(),
            'node_id' => $barcode->nodeId(),
        ];
    }
}
