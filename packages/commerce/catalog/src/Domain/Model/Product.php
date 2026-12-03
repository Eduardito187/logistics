<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\Model;

use Commerce\Catalog\Domain\Event\ProductArchived;
use Commerce\Catalog\Domain\Event\ProductBarcodesChanged;
use Commerce\Catalog\Domain\Event\ProductDrafted;
use Commerce\Catalog\Domain\Event\ProductPhysicalSpecChanged;
use Commerce\Catalog\Domain\Event\ProductPriorityChanged;
use Commerce\Catalog\Domain\Event\ProductPublished;
use Commerce\Catalog\Domain\Event\ProductSupplierChanged;
use Commerce\Catalog\Domain\Exception\CatalogException;
use Commerce\Catalog\Domain\ValueObject\Barcode;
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
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Producto del catálogo / PIM (ADR 018, Fase 0 de comercio).
 *
 * Custodia su identidad, dueño (seller; null = producto propio OWNED de Dismac, coherente con ADR 017),
 * categoría, nombre, descripción, SKU canónico, estado de publicación y sus variantes/medios. Las
 * variantes y los medios son value objects que viven DENTRO del agregado (se persisten como JSON en la
 * fila del producto), no entidades con identidad propia: el producto es la frontera de consistencia.
 *
 * El precio NO vive acá: lo resuelve el contexto `pricing` (ADR 018). El stock/ATP lo resuelve
 * `inventory` por un puerto de lectura; el SKU canónico es el puente 1:1.
 *
 * Las medidas físicas ({@see PhysicalSpec}: peso y L×A×H) son un atributo del producto (Roadmap 02,
 * Fase 2.0): se editan en el admin o llegan por SKU desde Magento/integraciones. Pueden faltar o ser
 * parciales; nunca bloquean nada (el stock tampoco es una regla del catálogo).
 */
final class Product extends AggregateRoot
{
    /**
     * @param list<ProductVariant> $variants
     * @param list<MediaAsset>     $media
     * @param list<Barcode>        $barcodes
     */
    private function __construct(
        private readonly ProductId $id,
        private readonly ?Uuid $sellerId,
        private ?CategoryId $categoryId,
        private string $name,
        private ?string $description,
        private readonly Sku $canonicalSku,
        private ProductStatus $status,
        private array $variants,
        private array $media,
        private PhysicalSpec $physicalSpec,
        private array $barcodes,
        private SupplierRef $supplier,
        private ProductPriority $priority,
    ) {}

    /**
     * Da de alta un producto nuevo en borrador. El dueño (seller) es opcional: null = producto propio.
     */
    public static function draft(
        ProductId $id,
        ?Uuid $sellerId,
        string $name,
        Sku $canonicalSku,
        ?string $description = null,
        ?CategoryId $categoryId = null,
    ): self {
        $name = trim($name);
        if ($name === '') {
            throw CatalogException::because('El nombre del producto no puede estar vacío.');
        }
        $description = $description !== null ? trim($description) : null;

        $product = new self(
            $id,
            $sellerId,
            $categoryId,
            $name,
            $description === '' ? null : $description,
            $canonicalSku,
            ProductStatus::Draft,
            [],
            [],
            PhysicalSpec::empty(),
            [],
            SupplierRef::empty(),
            ProductPriority::default(),
        );
        $product->recordEvent(new ProductDrafted(
            $id->toString(),
            $sellerId?->value,
            $name,
            $canonicalSku->value,
        ));

        return $product;
    }

    /**
     * Reconstituye un producto desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<ProductVariant> $variants
     * @param list<MediaAsset>     $media
     * @param ?list<Barcode>       $barcodes
     */
    public static function reconstitute(
        ProductId $id,
        ?Uuid $sellerId,
        ?CategoryId $categoryId,
        string $name,
        ?string $description,
        Sku $canonicalSku,
        ProductStatus $status,
        array $variants,
        array $media,
        ?PhysicalSpec $physicalSpec = null,
        ?array $barcodes = null,
        ?SupplierRef $supplier = null,
        ?ProductPriority $priority = null,
    ): self {
        return new self(
            $id,
            $sellerId,
            $categoryId,
            $name,
            $description,
            $canonicalSku,
            $status,
            $variants,
            $media,
            $physicalSpec ?? PhysicalSpec::empty(),
            $barcodes ?? [],
            $supplier ?? SupplierRef::empty(),
            $priority ?? ProductPriority::default(),
        );
    }

    /**
     * Define (reemplaza) las medidas físicas del producto. Idempotente: si la ficha no cambia, no hace
     * nada ni graba evento. Una ficha vacía o parcial es válida (las medidas faltantes no bloquean).
     */
    public function definePhysicalSpec(PhysicalSpec $spec): void
    {
        if ($this->physicalSpec->equals($spec)) {
            return;
        }
        $this->physicalSpec = $spec;
        $this->recordEvent(new ProductPhysicalSpecChanged(
            $this->id->toString(),
            $this->canonicalSku->value,
            $spec->weightKg,
            $spec->lengthCm,
            $spec->widthCm,
            $spec->heightCm,
            $spec->volumeM3(),
        ));
    }

    /**
     * Define (reemplaza) los códigos de barras de fábrica del producto (F4.1). Idempotente: si el juego no
     * cambia, no graba evento. Un juego vacío es válido (el producto todavía no tiene códigos cargados).
     */
    public function setBarcodes(Barcodes $barcodes): void
    {
        if (Barcodes::of($this->barcodes)->equals($barcodes)) {
            return;
        }
        $this->barcodes = $barcodes->all();
        $this->recordEvent(new ProductBarcodesChanged(
            $this->id->toString(),
            $this->canonicalSku->value,
            $barcodes,
        ));
    }

    /**
     * Asigna (reemplaza) la referencia de proveedor del producto (F4.2). Idempotente: si no cambia, no
     * graba evento. Una referencia vacía es válida (sin proveedor asignado).
     */
    public function assignSupplier(SupplierRef $supplier): void
    {
        if ($this->supplier->equals($supplier)) {
            return;
        }
        $this->supplier = $supplier;
        $this->recordEvent(new ProductSupplierChanged(
            $this->id->toString(),
            $this->canonicalSku->value,
            $supplier->code,
            $supplier->name,
        ));
    }

    /**
     * Fija la prioridad operativa del producto (F3 catálogo): hot | normal. Idempotente: si no cambia, no
     * graba evento.
     */
    public function setPriority(ProductPriority $priority): void
    {
        if ($this->priority === $priority) {
            return;
        }
        $this->priority = $priority;
        $this->recordEvent(new ProductPriorityChanged(
            $this->id->toString(),
            $this->canonicalSku->value,
            $priority->value,
        ));
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw CatalogException::because('El nombre del producto no puede estar vacío.');
        }
        $this->name = $name;
    }

    public function describe(?string $description): void
    {
        $description = $description !== null ? trim($description) : null;
        $this->description = $description === '' ? null : $description;
    }

    public function categorize(?CategoryId $categoryId): void
    {
        $this->categoryId = $categoryId;
    }

    /**
     * Agrega una variante. El SKU de la variante es único dentro del producto.
     */
    public function addVariant(ProductVariant $variant): void
    {
        foreach ($this->variants as $existing) {
            if ($existing->sku->equals($variant->sku)) {
                throw CatalogException::because(
                    "El producto ya tiene una variante con el SKU {$variant->sku->value}.",
                );
            }
        }
        $this->variants[] = $variant;
    }

    public function removeVariant(Sku $sku): void
    {
        $this->variants = array_values(array_filter(
            $this->variants,
            static fn (ProductVariant $variant): bool => !$variant->sku->equals($sku),
        ));
    }

    public function addMedia(MediaAsset $media): void
    {
        $this->media[] = $media;
    }

    /**
     * Publica el producto (idempotente: si ya está publicado, no hace nada ni graba evento).
     */
    public function publish(): void
    {
        if ($this->status === ProductStatus::Published) {
            return;
        }
        $this->status = ProductStatus::Published;
        $this->recordEvent(new ProductPublished(
            $this->id->toString(),
            $this->name,
            $this->canonicalSku->value,
            $this->categoryId?->toString(),
            array_map(static fn (ProductVariant $variant): string => $variant->sku->value, $this->variants),
        ));
    }

    /**
     * Archiva el producto (idempotente).
     */
    public function archive(): void
    {
        if ($this->status === ProductStatus::Archived) {
            return;
        }
        $this->status = ProductStatus::Archived;
        $this->recordEvent(new ProductArchived($this->id->toString()));
    }

    public function id(): ProductId
    {
        return $this->id;
    }

    public function sellerId(): ?Uuid
    {
        return $this->sellerId;
    }

    public function categoryId(): ?CategoryId
    {
        return $this->categoryId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function canonicalSku(): Sku
    {
        return $this->canonicalSku;
    }

    public function status(): ProductStatus
    {
        return $this->status;
    }

    /**
     * @return list<ProductVariant>
     */
    public function variants(): array
    {
        return $this->variants;
    }

    /**
     * @return list<MediaAsset>
     */
    public function media(): array
    {
        return $this->media;
    }

    public function physicalSpec(): PhysicalSpec
    {
        return $this->physicalSpec;
    }

    /**
     * @return list<Barcode>
     */
    public function barcodes(): array
    {
        return $this->barcodes;
    }

    public function supplier(): SupplierRef
    {
        return $this->supplier;
    }

    public function priority(): ProductPriority
    {
        return $this->priority;
    }
}
