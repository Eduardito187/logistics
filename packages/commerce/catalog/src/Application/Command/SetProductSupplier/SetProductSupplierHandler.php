<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Command\SetProductSupplier;

use Commerce\Catalog\Application\Exception\ProductNotFound;
use Commerce\Catalog\Domain\Contract\ProductRepository;
use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\ProductId;
use Commerce\Catalog\Domain\ValueObject\Sku;
use Commerce\Catalog\Domain\ValueObject\SupplierRef;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Asigna la referencia de proveedor de un producto existente, buscado por id o por SKU canónico.
 *
 * Persiste y publica `catalog.product_supplier_changed` al outbox en la misma transacción (solo si cambió).
 *
 * @implements CommandHandler<SetProductSupplier>
 */
final readonly class SetProductSupplierHandler implements CommandHandler
{
    public function __construct(
        private ProductRepository $products,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetProductSupplier);

        $product = $this->resolve($command);

        $product->assignSupplier(SupplierRef::of($command->code, $command->name));

        $this->products->save($product);

        $this->recordEvents->record($product->releaseEvents(), 'catalog.product');
    }

    private function resolve(SetProductSupplier $command): Product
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
