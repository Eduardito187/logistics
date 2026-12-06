<?php

declare(strict_types=1);

use Commerce\Catalog\Domain\Event\ProductArchived;
use Commerce\Catalog\Domain\Event\ProductBarcodesChanged;
use Commerce\Catalog\Domain\Event\ProductDrafted;
use Commerce\Catalog\Domain\Event\ProductPriorityChanged;
use Commerce\Catalog\Domain\Event\ProductPublished;
use Commerce\Catalog\Domain\Event\ProductSupplierChanged;
use Commerce\Catalog\Domain\Exception\CatalogException;
use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\Barcode;
use Commerce\Catalog\Domain\ValueObject\Barcodes;
use Commerce\Catalog\Domain\ValueObject\Gtin;
use Commerce\Catalog\Domain\ValueObject\PackLevel;
use Commerce\Catalog\Domain\ValueObject\ProductId;
use Commerce\Catalog\Domain\ValueObject\ProductPriority;
use Commerce\Catalog\Domain\ValueObject\ProductStatus;
use Commerce\Catalog\Domain\ValueObject\ProductVariant;
use Commerce\Catalog\Domain\ValueObject\Sku;
use Commerce\Catalog\Domain\ValueObject\SupplierRef;
use Logistics\Shared\Domain\ValueObject\Uuid;

const PRODUCTTEST_GTIN_A = '96385074';
const PRODUCTTEST_GTIN_B = '4006381333931';
const PRODUCTTEST_SUPPLIER = 'Acme S.A.';

function catalogDraftProduct(): Product
{
    return Product::draft(
        ProductId::generate(),
        Uuid::generate(),
        'Televisor LED 55"',
        Sku::of('SKU-TV-55'),
        'Un televisor.',
    );
}

it('draft crea un producto en borrador y graba ProductDrafted', function (): void {
    $product = catalogDraftProduct();

    expect($product->status())->toBe(ProductStatus::Draft);

    $events = $product->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductDrafted::class);
    expect($events[0]->payload()['canonical_sku'])->toBe('SKU-TV-55');
});

it('draft rechaza nombre vacío', function (): void {
    expect(fn () => Product::draft(ProductId::generate(), null, '   ', Sku::of('SKU-X')))
        ->toThrow(CatalogException::class);
});

it('publish deja el producto publicado y graba ProductPublished una sola vez', function (): void {
    $product = catalogDraftProduct();
    $product->addVariant(ProductVariant::of(Sku::of('SKU-TV-55-NEG'), 'Negro'));
    $product->releaseEvents();

    $product->publish();
    expect($product->status())->toBe(ProductStatus::Published);

    $events = $product->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductPublished::class);
    expect($events[0]->payload()['variant_skus'])->toBe(['SKU-TV-55-NEG']);

    // Idempotente: publicar de nuevo no graba otro evento.
    $product->publish();
    expect($product->releaseEvents())->toHaveCount(0);
});

it('archive es idempotente y graba ProductArchived', function (): void {
    $product = catalogDraftProduct();
    $product->releaseEvents();

    $product->archive();
    $events = $product->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductArchived::class);

    $product->archive();
    expect($product->releaseEvents())->toHaveCount(0);
});

it('no permite dos variantes con el mismo SKU', function (): void {
    $product = catalogDraftProduct();
    $product->addVariant(ProductVariant::of(Sku::of('SKU-DUP'), 'A'));

    expect(fn () => $product->addVariant(ProductVariant::of(Sku::of('sku-dup'), 'B')))
        ->toThrow(CatalogException::class);

    expect($product->variants())->toHaveCount(1);
});

it('setBarcodes graba el evento solo si cambia y el payload rellena el sku null con el canónico', function (): void {
    $product = Product::draft(ProductId::generate(), null, 'Refrigerador', Sku::of('ref-01'));
    $product->releaseEvents();

    expect($product->barcodes())->toBe([]);

    $product->setBarcodes(Barcodes::of([
        Barcode::of(Gtin::of(PRODUCTTEST_GTIN_A), PackLevel::Each),
        Barcode::of(Gtin::of(PRODUCTTEST_GTIN_B), PackLevel::Case, 'REF-01-BOX'),
    ]));
    $events = $product->releaseEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductBarcodesChanged::class)
        ->and($events[0]->eventName())->toBe('catalog.product_barcodes_changed');

    $payload = $events[0]->payload();
    expect($payload['canonical_sku'])->toBe('REF-01')
        ->and($payload['barcodes'])->toBe([
            // PIN: el sku null se rellena con el SKU canónico del producto.
            ['gtin' => PRODUCTTEST_GTIN_A, 'pack_level' => 'each', 'sku' => 'REF-01'],
            ['gtin' => PRODUCTTEST_GTIN_B, 'pack_level' => 'case', 'sku' => 'REF-01-BOX'],
        ]);

    expect($product->barcodes())->toHaveCount(2);

    // Idempotente: el mismo juego no graba otro evento.
    $product->setBarcodes(Barcodes::of([
        Barcode::of(Gtin::of(PRODUCTTEST_GTIN_A), PackLevel::Each),
        Barcode::of(Gtin::of(PRODUCTTEST_GTIN_B), PackLevel::Case, 'REF-01-BOX'),
    ]));
    expect($product->releaseEvents())->toBe([]);
});

it('assignSupplier graba ProductSupplierChanged solo si cambia', function (): void {
    $product = Product::draft(ProductId::generate(), null, 'Cocina', Sku::of('coc-01'));
    $product->releaseEvents();

    $product->assignSupplier(SupplierRef::of('ACME-01', PRODUCTTEST_SUPPLIER));
    $events = $product->releaseEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductSupplierChanged::class)
        ->and($events[0]->eventName())->toBe('catalog.product_supplier_changed')
        ->and($events[0]->payload())->toBe([
            'canonical_sku' => 'COC-01',
            'supplier_code' => 'ACME-01',
            'supplier_name' => PRODUCTTEST_SUPPLIER,
        ]);

    // Idempotente: la misma referencia no graba otro evento.
    $product->assignSupplier(SupplierRef::of('ACME-01', PRODUCTTEST_SUPPLIER));
    expect($product->releaseEvents())->toBe([]);
});

it('setPriority graba ProductPriorityChanged solo si cambia', function (): void {
    $product = Product::draft(ProductId::generate(), null, 'Lavadora', Sku::of('lav-01'));
    $product->releaseEvents();

    expect($product->priority())->toBe(ProductPriority::Normal);

    // Fijar la prioridad por defecto no graba evento (no cambia).
    $product->setPriority(ProductPriority::Normal);
    expect($product->releaseEvents())->toBe([]);

    $product->setPriority(ProductPriority::Hot);
    $events = $product->releaseEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductPriorityChanged::class)
        ->and($events[0]->eventName())->toBe('catalog.product_priority_changed')
        ->and($events[0]->payload())->toBe([
            'canonical_sku' => 'LAV-01',
            'priority' => 'hot',
        ]);
    expect($product->priority())->toBe(ProductPriority::Hot);

    $product->setPriority(ProductPriority::Hot);
    expect($product->releaseEvents())->toBe([]);
});
