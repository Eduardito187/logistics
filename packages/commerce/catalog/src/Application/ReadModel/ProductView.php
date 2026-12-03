<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\ReadModel;

use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\Barcode;
use Commerce\Catalog\Domain\ValueObject\MediaAsset;
use Commerce\Catalog\Domain\ValueObject\ProductVariant;

/**
 * Proyección de lectura de un producto para listados, API y storefront. Primitivos: no expone dominio.
 */
final readonly class ProductView
{
    /**
     * @param list<array{sku: string, name: string, attributes: array<string, string>}>                           $variants
     * @param list<array{path: string, alt: string, position: int}>                                               $media
     * @param array{weight_kg: ?float, length_cm: ?float, width_cm: ?float, height_cm: ?float, volume_m3: ?float} $physicalSpec
     * @param list<array{gtin: string, pack_level: string, sku: ?string}>                                         $barcodes
     * @param array{code: ?string, name: ?string}                                                                 $supplier
     */
    private function __construct(
        public string $id,
        public ?string $sellerId,
        public ?string $categoryId,
        public string $name,
        public ?string $description,
        public string $canonicalSku,
        public string $status,
        public array $variants,
        public array $media,
        public array $physicalSpec,
        public array $barcodes,
        public array $supplier,
        public string $priority,
    ) {}

    public static function fromDomain(Product $product): self
    {
        return new self(
            $product->id()->toString(),
            $product->sellerId()?->value,
            $product->categoryId()?->toString(),
            $product->name(),
            $product->description(),
            $product->canonicalSku()->value,
            $product->status()->value,
            array_map(static fn (ProductVariant $variant): array => $variant->toArray(), $product->variants()),
            array_map(static fn (MediaAsset $media): array => $media->toArray(), $product->media()),
            $product->physicalSpec()->toArray(),
            array_map(static fn (Barcode $barcode): array => $barcode->toArray(), $product->barcodes()),
            $product->supplier()->toArray(),
            $product->priority()->value,
        );
    }

    /**
     * @return array{id: string, seller_id: ?string, category_id: ?string, name: string, description: ?string, canonical_sku: string, status: string, variants: list<array{sku: string, name: string, attributes: array<string, string>}>, media: list<array{path: string, alt: string, position: int}>, physical_spec: array{weight_kg: ?float, length_cm: ?float, width_cm: ?float, height_cm: ?float, volume_m3: ?float}, barcodes: list<array{gtin: string, pack_level: string, sku: ?string}>, supplier: array{code: ?string, name: ?string}, priority: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'seller_id' => $this->sellerId,
            'category_id' => $this->categoryId,
            'name' => $this->name,
            'description' => $this->description,
            'canonical_sku' => $this->canonicalSku,
            'status' => $this->status,
            'variants' => $this->variants,
            'media' => $this->media,
            // Medidas físicas (Fase 2.0); el volumen es derivado (null si falta alguna dimensión).
            'physical_spec' => $this->physicalSpec,
            // Códigos de barras de fábrica (F4.1); sku null = SKU canónico del producto.
            'barcodes' => $this->barcodes,
            // Referencia de proveedor (F4.2) y prioridad operativa (F3 catálogo).
            'supplier' => $this->supplier,
            'priority' => $this->priority,
        ];
    }
}
