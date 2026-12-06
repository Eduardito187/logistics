<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Command\SetProductBarcodes;

use Commerce\Catalog\Application\Exception\ProductNotFound;
use Commerce\Catalog\Domain\Contract\ProductRepository;
use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\Barcode;
use Commerce\Catalog\Domain\ValueObject\Barcodes;
use Commerce\Catalog\Domain\ValueObject\Gtin;
use Commerce\Catalog\Domain\ValueObject\PackLevel;
use Commerce\Catalog\Domain\ValueObject\ProductId;
use Commerce\Catalog\Domain\ValueObject\Sku;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Define los códigos de barras de fábrica de un producto existente, buscado por id o por SKU canónico.
 *
 * Valida cada GTIN estricto (dígito verificador GS1) y el nivel de empaque en el VO; rechaza GTIN duplicado.
 * Persiste y publica `catalog.product_barcodes_changed` al outbox en la misma transacción (solo si cambió).
 *
 * @implements CommandHandler<SetProductBarcodes>
 */
final readonly class SetProductBarcodesHandler implements CommandHandler
{
    public function __construct(
        private ProductRepository $products,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetProductBarcodes);

        $product = $this->resolve($command);

        $barcodes = Barcodes::of(array_map(
            static fn (array $item): Barcode => Barcode::of(
                Gtin::of((string) $item['gtin']),
                PackLevel::fromLoose((string) $item['pack_level']),
                isset($item['sku']) ? (string) $item['sku'] : null,
            ),
            array_values($command->barcodes),
        ));

        $product->setBarcodes($barcodes);

        $this->products->save($product);

        $this->recordEvents->record($product->releaseEvents(), 'catalog.product');
    }

    private function resolve(SetProductBarcodes $command): Product
    {
        if ($command->productId !== null && $command->productId !== '') {
            return $this->products->findById(ProductId::fromString($command->productId))
                ?? throw ProductNotFound::withId($command->productId);
        }

        if ($command->sku !== null && trim($command->sku) !== '') {
            $sku = Sku::of($command->sku);

            return $this->products->findByCanonicalSku($sku)
                ?? throw ProductNotFound::withSku($sku->value);
        }

        throw ProductNotFound::withoutReference();
    }
}
