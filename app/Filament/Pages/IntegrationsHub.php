<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Access\Presentation\Filament\Concerns\AdminOnly;
use Logistics\Outbox\Presentation\Filament\Resources\OutboxMessageResource;
use Logistics\SapConnector\Presentation\Filament\Resources\MaterialMappingResource;
use Logistics\SapConnector\Presentation\Filament\Resources\SapNotificationResource;
use Logistics\SapConnector\Presentation\Filament\Resources\StockTransferResource;
use Logistics\Settings\Presentation\Filament\Resources\SettingVersionResource;

/**
 * Hub de sección «Integrations & system»: la casa del plumbing hacia sistemas externos (SAP) y de la
 * mecánica interna de la plataforma (outbox, versiones de configuración). En vez de cinco ítems técnicos
 * sueltos en Settings, ofrece tarjetas grandes por tema, cada una al recurso real.
 *
 * Gating admin-only (igual que los recursos que agrupa, todos AdminOnly): un supervisor no ve un hub vacío.
 * Solo presentación: cada tarjeta aparece si el usuario puede acceder al recurso destino (FilamentLink).
 */
final class IntegrationsHub extends SectionHubPage
{
    use AdminOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-server-stack';

    protected static ?int $navigationSort = 3;

    protected static string $routePath = '/settings-integrations';

    public static function getNavigationLabel(): string
    {
        return __('Integrations & system');
    }

    public function getTitle(): string
    {
        return __('Integrations & system');
    }

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }

    public function hubEyebrow(): string
    {
        return __('Settings');
    }

    public function hubTitle(): string
    {
        return __('Integrations & system');
    }

    public function hubSubtitle(): string
    {
        return __('SAP plumbing and the platform\'s internal machinery — outbox and configuration history.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => MaterialMappingResource::class, 'label' => __('SAP material mappings'), 'description' => __('How our SKUs map to SAP materials.'), 'icon' => 'heroicon-o-arrows-right-left', 'tone' => 'primary'],
            ['class' => SapNotificationResource::class, 'label' => __('SAP notifications'), 'description' => __('Messages exchanged with SAP.'), 'icon' => 'heroicon-o-bell-alert'],
            ['class' => StockTransferResource::class, 'label' => __('Stock transfers'), 'description' => __('Stock movements synced with SAP.'), 'icon' => 'heroicon-o-truck'],
            ['class' => OutboxMessageResource::class, 'label' => __('Outbox messages'), 'description' => __('The transactional outbox: queued, retried and dead-lettered events.'), 'icon' => 'heroicon-o-inbox-arrow-down'],
            ['class' => SettingVersionResource::class, 'label' => __('Setting versions'), 'description' => __('The change history of platform configuration.'), 'icon' => 'heroicon-o-adjustments-horizontal'],
        ]);
    }
}
