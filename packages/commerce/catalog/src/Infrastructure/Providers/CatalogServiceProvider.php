<?php

declare(strict_types=1);

namespace Commerce\Catalog\Infrastructure\Providers;

use Commerce\Catalog\Application\Command\AddProductVariant\AddProductVariant;
use Commerce\Catalog\Application\Command\AddProductVariant\AddProductVariantHandler;
use Commerce\Catalog\Application\Command\ArchiveProduct\ArchiveProduct;
use Commerce\Catalog\Application\Command\ArchiveProduct\ArchiveProductHandler;
use Commerce\Catalog\Application\Command\CreateCategory\CreateCategory;
use Commerce\Catalog\Application\Command\CreateCategory\CreateCategoryHandler;
use Commerce\Catalog\Application\Command\DraftProduct\DraftProduct;
use Commerce\Catalog\Application\Command\DraftProduct\DraftProductHandler;
use Commerce\Catalog\Application\Command\PublishProduct\PublishProduct;
use Commerce\Catalog\Application\Command\PublishProduct\PublishProductHandler;
use Commerce\Catalog\Application\Command\SetCategoryPhysicalDefaults\SetCategoryPhysicalDefaults;
use Commerce\Catalog\Application\Command\SetCategoryPhysicalDefaults\SetCategoryPhysicalDefaultsHandler;
use Commerce\Catalog\Application\Command\SetProductBarcodes\SetProductBarcodes;
use Commerce\Catalog\Application\Command\SetProductBarcodes\SetProductBarcodesHandler;
use Commerce\Catalog\Application\Command\SetProductPhysicalSpec\SetProductPhysicalSpec;
use Commerce\Catalog\Application\Command\SetProductPhysicalSpec\SetProductPhysicalSpecHandler;
use Commerce\Catalog\Application\Command\SetProductPriority\SetProductPriority;
use Commerce\Catalog\Application\Command\SetProductPriority\SetProductPriorityHandler;
use Commerce\Catalog\Application\Command\SetProductSupplier\SetProductSupplier;
use Commerce\Catalog\Application\Command\SetProductSupplier\SetProductSupplierHandler;
use Commerce\Catalog\Application\Contract\ProductAvailabilityReader;
use Commerce\Catalog\Application\Query\GetProduct\GetProduct;
use Commerce\Catalog\Application\Query\GetProduct\GetProductHandler;
use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySkuHandler;
use Commerce\Catalog\Application\Query\ListCategories\ListCategories;
use Commerce\Catalog\Application\Query\ListCategories\ListCategoriesHandler;
use Commerce\Catalog\Application\Query\ListProducts\ListProducts;
use Commerce\Catalog\Application\Query\ListProducts\ListProductsHandler;
use Commerce\Catalog\Domain\Contract\CategoryRepository;
use Commerce\Catalog\Domain\Contract\ProductRepository;
use Commerce\Catalog\Infrastructure\Console\BackfillCatalogFromOrdersCommand;
use Commerce\Catalog\Infrastructure\Persistence\Eloquent\Repository\EloquentCategoryRepository;
use Commerce\Catalog\Infrastructure\Persistence\Eloquent\Repository\EloquentProductRepository;
use Commerce\Catalog\Infrastructure\ReadModel\InventoryProductAvailabilityReader;
use Illuminate\Support\ServiceProvider;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Catalog (PIM de comercio: productos, categorías, variantes, medios).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle el proyecto. El núcleo SharedServiceProvider va primero.
 */
final class CatalogServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        DraftProduct::class => DraftProductHandler::class,
        PublishProduct::class => PublishProductHandler::class,
        ArchiveProduct::class => ArchiveProductHandler::class,
        AddProductVariant::class => AddProductVariantHandler::class,
        CreateCategory::class => CreateCategoryHandler::class,
        // Medidas físicas (Roadmap 02, Fase 2.0).
        SetProductPhysicalSpec::class => SetProductPhysicalSpecHandler::class,
        SetCategoryPhysicalDefaults::class => SetCategoryPhysicalDefaultsHandler::class,
        // Sourcing y prioridad (OLA I, F4.1/F4.2/F3).
        SetProductBarcodes::class => SetProductBarcodesHandler::class,
        SetProductSupplier::class => SetProductSupplierHandler::class,
        SetProductPriority::class => SetProductPriorityHandler::class,
        GetProduct::class => GetProductHandler::class,
        GetProductBySku::class => GetProductBySkuHandler::class,
        ListProducts::class => ListProductsHandler::class,
        ListCategories::class => ListCategoriesHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(ProductRepository::class, EloquentProductRepository::class);
        $this->app->bind(CategoryRepository::class, EloquentCategoryRepository::class);
        // Puerto de disponibilidad: lectura cruzada read-only contra la tabla de inventory (sin acople).
        $this->app->bind(ProductAvailabilityReader::class, static function ($app): ProductAvailabilityReader {
            return new InventoryProductAvailabilityReader($app->make('db')->connection());
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillCatalogFromOrdersCommand::class,
            ]);
        }

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
    }
}
