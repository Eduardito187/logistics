<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Command\SetProductPriority;

use Commerce\Catalog\Application\Exception\ProductNotFound;
use Commerce\Catalog\Domain\Contract\ProductRepository;
use Commerce\Catalog\Domain\Model\Product;
use Commerce\Catalog\Domain\ValueObject\ProductId;
use Commerce\Catalog\Domain\ValueObject\ProductPriority;
use Commerce\Catalog\Domain\ValueObject\Sku;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Fija la prioridad operativa de un producto existente, buscado por id o por SKU canónico.
 *
 * Persiste y publica `catalog.product_priority_changed` al outbox en la misma transacción (solo si cambió).
 *
 * @implements CommandHandler<SetProductPriority>
 */
final readonly class SetProductPriorityHandler implements CommandHandler
{
    public function __construct(
        private ProductRepository $products,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetProductPriority);

        $product = $this->resolve($command);

        $product->setPriority(ProductPriority::fromLoose($command->priority));

        $this->products->save($product);

        $this->recordEvents->record($product->releaseEvents(), 'catalog.product');
    }

    private function resolve(SetProductPriority $command): Product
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
