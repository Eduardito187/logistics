<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Commerce\Accounts\Presentation\Filament\Resources\BusinessAccountResource;
use Commerce\Catalog\Presentation\Filament\Resources\ProductResource;
use Commerce\Orders\Presentation\Filament\Resources\OrderResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Hub de sección «Catálogo y ventas»: la casa de lo que se vende y a quién. Reúne el catálogo de productos,
 * las cuentas de empresa (B2B) y la lista completa de pedidos, y enlaza al tablero del pipeline y al
 * directorio de clientes que ya funcionan como landing. En vez de recursos sueltos en el menú, ofrece pocas
 * tarjetas grandes y llanas, una por tarea.
 *
 * Solo presentación: cada tarjeta apunta a un recurso/página real y aparece solo si el usuario puede
 * acceder. Alcance de oficina (administrador/supervisor). Tras el rediseño del menú (solo hubs en la barra),
 * el pipeline, el directorio de clientes y el de socios comerciales viven como tarjetas de este hub.
 */
final class CatalogSalesHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cube';

    // Banda de hubs (Ola 9, ver DispatchHub): lidera el grupo «Orders & customers» (lo que se vende y a quién).
    protected static ?int $navigationSort = -14;

    protected static string $routePath = '/catalog-sales';

    public static function getNavigationLabel(): string
    {
        return __('Catalog & sales');
    }

    public function getTitle(): string
    {
        return __('Catalog & sales');
    }

    public static function getNavigationGroup(): string
    {
        return __('Orders & customers');
    }

    public function hubEyebrow(): string
    {
        return __('Catalog & sales');
    }

    public function hubTitle(): string
    {
        return __('What do you want to work on?');
    }

    public function hubSubtitle(): string
    {
        return __('What we sell and who we sell to: catalog, orders and company accounts.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => OrderResource::class, 'label' => __('Orders'), 'description' => __('Every customer order with its status and total.'), 'icon' => 'heroicon-o-shopping-bag', 'tone' => 'primary'],
            ['class' => OrderPipeline::class, 'label' => __('Order pipeline'), 'description' => __('The commercial flow of orders, board by stage.'), 'icon' => 'heroicon-o-view-columns'],
            ['class' => ProductResource::class, 'label' => __('Product catalog'), 'description' => __('The products we sell and their details.'), 'icon' => 'heroicon-o-cube'],
            ['class' => BusinessAccountResource::class, 'label' => __('Business accounts'), 'description' => __('Company (B2B) customers and their commercial terms.'), 'icon' => 'heroicon-o-building-office-2'],
            ['class' => CustomersDirectory::class, 'label' => __('Customers'), 'description' => __('Find a customer and open their 360 profile.'), 'icon' => 'heroicon-o-user-group'],
            ['class' => PartnersDirectory::class, 'label' => __('Business partners'), 'description' => __('Carriers and sellers: the third parties we work with.'), 'icon' => 'heroicon-o-building-storefront'],
        ]);
    }
}
