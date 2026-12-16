<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Compensation\Presentation\Filament\Resources\CompensationCaseResource;
use Logistics\Compensation\Presentation\Filament\Resources\VoucherResource;
use Logistics\Returns\Presentation\Filament\Resources\ReturnResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Tracking\Presentation\Filament\Resources\SatisfactionSurveyResource;
use Logistics\Tracking\Presentation\Filament\Resources\ShipmentTrackingResource;

/**
 * Hub de sección «Atención al cliente / posventa»: la casa de lo que pasa DESPUÉS de la venta —seguir el
 * envío, resolver un reclamo con compensación o vale, recibir una devolución y leer la calificación del
 * cliente—. En vez de cinco ítems sueltos y revueltos en el menú, ofrece tarjetas grandes y llanas, una por
 * tarea de posventa, cada una entrando directo a su pantalla real.
 *
 * Solo presentación: cada tarjeta apunta a un recurso real y aparece solo si el usuario puede acceder.
 * Alcance de oficina (administrador/supervisor). Tras el rediseño del menú (solo hubs en la barra), el
 * seguimiento de envíos vive como tarjeta de este hub; los roles de campo lo usan desde la app y la barra
 * inferior mobile, no desde el menú lateral del backoffice.
 */
final class CustomerCareHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-lifebuoy';

    // Banda de hubs (Ola 9, ver DispatchHub): segundo del grupo «Orders & customers» (posventa, tras la venta).
    protected static ?int $navigationSort = -13;

    protected static string $routePath = '/customer-care';

    public static function getNavigationLabel(): string
    {
        return __('Customer care');
    }

    public function getTitle(): string
    {
        return __('Customer care');
    }

    public static function getNavigationGroup(): string
    {
        return __('Orders & customers');
    }

    public function hubEyebrow(): string
    {
        return __('Customer care');
    }

    public function hubTitle(): string
    {
        return __('What do you need to handle?');
    }

    public function hubSubtitle(): string
    {
        return __('Everything that happens after the sale: tracking, claims, returns and feedback.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => ShipmentTrackingResource::class, 'label' => __('Shipment tracking'), 'description' => __('Follow each order on its way to the customer.'), 'icon' => 'heroicon-o-map-pin', 'tone' => 'primary'],
            ['class' => CompensationCaseResource::class, 'label' => __('Compensation cases'), 'description' => __('The problem and the decision when a delivery goes wrong.'), 'icon' => 'heroicon-o-lifebuoy'],
            ['class' => VoucherResource::class, 'label' => __('Vouchers'), 'description' => __('Credits issued to customers from approved cases.'), 'icon' => 'heroicon-o-ticket'],
            ['class' => ReturnResource::class, 'label' => __('Returns'), 'description' => __('Items customers send back and how they are disposed.'), 'icon' => 'heroicon-o-arrow-uturn-left'],
            ['class' => SatisfactionSurveyResource::class, 'label' => __('Satisfaction surveys'), 'description' => __('How customers rated their deliveries.'), 'icon' => 'heroicon-o-star'],
        ]);
    }
}
