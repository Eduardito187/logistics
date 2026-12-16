<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource;
use Logistics\Fleet\Presentation\Filament\Resources\ChecklistTemplateResource;
use Logistics\Labels\Presentation\Filament\Resources\PrinterResource;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTemplateResource;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTypeRuleResource;
use Logistics\Notifications\Presentation\Filament\Resources\NotificationResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Hub de sección «Notifications & devices»: la casa de cómo la plataforma avisa (plantillas, reglas y
 * bitácora de mensajes) y de los catálogos operativos de apoyo (impresoras, checklists de flota, motivos
 * de no-entrega). En vez de seis ítems técnicos sueltos en Settings, tarjetas grandes y llanas por tema.
 *
 * Gating OfficeOnly (admin + supervisor): es el alcance más amplio que abarca los recursos agrupados. Las
 * tarjetas de los recursos admin-only (plantillas/reglas/bitácora) se filtran solas por su propio
 * canAccess vía FilamentLink, así un supervisor ve solo los catálogos que sí puede tocar, sin hub vacío.
 */
final class NotificationsSettingsHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-bell';

    // Banda de hubs (Ola 9, ver DispatchHub): tercero del grupo «Settings».
    protected static ?int $navigationSort = -12;

    protected static string $routePath = '/settings-notifications';

    public static function getNavigationLabel(): string
    {
        return __('Notifications & devices');
    }

    public function getTitle(): string
    {
        return __('Notifications & devices');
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
        return __('Notifications & devices');
    }

    public function hubSubtitle(): string
    {
        return __('How we message people and the operational catalogs that support the field.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => MessageTemplateResource::class, 'label' => __('Message templates'), 'description' => __('The wording of the messages we send.'), 'icon' => 'heroicon-o-document-text', 'tone' => 'primary'],
            ['class' => MessageTypeRuleResource::class, 'label' => __('Message rules'), 'description' => __('When and how each message type is sent.'), 'icon' => 'heroicon-o-adjustments-horizontal'],
            ['class' => NotificationResource::class, 'label' => __('Notification log'), 'description' => __('A record of every message the platform sent.'), 'icon' => 'heroicon-o-bell-alert'],
            ['class' => PrinterResource::class, 'label' => __('Printers'), 'description' => __('Label printers available on the shop floor.'), 'icon' => 'heroicon-o-printer'],
            ['class' => ChecklistTemplateResource::class, 'label' => __('Checklist templates'), 'description' => __('Fleet fitness checklists drivers must complete.'), 'icon' => 'heroicon-o-clipboard-document-check'],
            ['class' => FailureReasonResource::class, 'label' => __('Failure reasons'), 'description' => __('The catalog of non-delivery reasons.'), 'icon' => 'heroicon-o-exclamation-triangle'],
        ]);
    }
}
