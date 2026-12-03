<?php

declare(strict_types=1);

namespace Commerce\Catalog\Infrastructure\Persistence\Eloquent\Mapper;

use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\Barcodes;
use Commerce\Catalog\Domain\ValueObject\CategoryId;
use Commerce\Catalog\Domain\ValueObject\MediaAsset;
use Commerce\Catalog\Domain\ValueObject\PhysicalSpec;
use Commerce\Catalog\Domain\ValueObject\ProductId;
use Commerce\Catalog\Domain\ValueObject\ProductPriority;
use Commerce\Catalog\Domain\ValueObject\ProductStatus;
use Commerce\Catalog\Domain\ValueObject\ProductVariant;
use Commerce\Catalog\Domain\ValueObject\Sku;
use Commerce\Catalog\Domain\ValueObject\SupplierRef;
use Commerce\Catalog\Infrastructure\Persistence\Eloquent\Model\ProductRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Traduce entre el agregado Product (dominio) y su fila Eloquent. Único punto que conoce ambos lados.
 */
final class ProductMapper
{
    public function toDomain(ProductRecord $record): Product
    {
        return Product::reconstitute(
            ProductId::fromString($record->id),
            $record->seller_id !== null ? Uuid::fromString($record->seller_id) : null,
            $record->category_id !== null ? CategoryId::fromString($record->category_id) : null,
            $record->name,
            $record->description,
            Sku::of($record->canonical_sku),
            ProductStatus::fromLoose($record->status),
            array_values(array_map(
                static fn (array $variant): ProductVariant => ProductVariant::fromArray($variant),
                $record->variants,
            )),
            array_values(array_map(
                static fn (array $media): MediaAsset => MediaAsset::fromArray($media),
                $record->media,
            )),
            PhysicalSpec::fromArray([
                'weight_kg' => $record->weight_kg,
                'length_cm' => $record->length_cm,
                'width_cm' => $record->width_cm,
                'height_cm' => $record->height_cm,
            ]),
            // Reconstitución TOLERANTE: la migración rellena las filas viejas con '[]' y 'normal'.
            Barcodes::fromArray($record->barcodes)->all(),
            SupplierRef::fromArray([
                'code' => $record->supplier_code,
                'name' => $record->supplier_name,
            ]),
            ProductPriority::tryFromLoose($record->priority) ?? ProductPriority::default(),
        );
    }

    /**
     * @return array{id: string, seller_id: ?string, category_id: ?string, name: string, description: ?string, canonical_sku: string, status: string, variants: list<array{sku: string, name: string, attributes: array<string, string>}>, media: list<array{path: string, alt: string, position: int}>, weight_kg: ?float, length_cm: ?float, width_cm: ?float, height_cm: ?float, barcodes: list<array{gtin: string, pack_level: string, sku: ?string}>, supplier_code: ?string, supplier_name: ?string, priority: string}
     */
    public function toRow(Product $product): array
    {
        return [
            'id' => $product->id()->toString(),
            'seller_id' => $product->sellerId()?->value,
            'category_id' => $product->categoryId()?->toString(),
            'name' => $product->name(),
            'description' => $product->description(),
            'canonical_sku' => $product->canonicalSku()->value,
            'status' => $product->status()->value,
            'variants' => array_values(array_map(
                static fn (ProductVariant $variant): array => $variant->toArray(),
                $product->variants(),
            )),
            'media' => array_values(array_map(
                static fn (MediaAsset $media): array => $media->toArray(),
                $product->media(),
            )),
            'weight_kg' => $product->physicalSpec()->weightKg,
            'length_cm' => $product->physicalSpec()->lengthCm,
            'width_cm' => $product->physicalSpec()->widthCm,
            'height_cm' => $product->physicalSpec()->heightCm,
            'barcodes' => Barcodes::of($product->barcodes())->toArray(),
            'supplier_code' => $product->supplier()->code,
            'supplier_name' => $product->supplier()->name,
            'priority' => $product->priority()->value,
        ];
    }
}
