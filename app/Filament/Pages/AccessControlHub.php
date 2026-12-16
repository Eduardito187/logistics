<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Access\Presentation\Filament\Concerns\AdminOnly;
use Logistics\Access\Presentation\Filament\Resources\AuditLogResource;
use Logistics\Access\Presentation\Filament\Resources\IntegrationTokenResource;
use Logistics\Access\Presentation\Filament\Resources\PermissionResource;
use Logistics\Access\Presentation\Filament\Resources\RoleResource;

/**
 * Hub de sección «Access & security»: la casa de la seguridad de la plataforma (RBAC, credenciales y
 * auditoría). En vez de cuatro ítems técnicos sueltos revueltos en Settings, ofrece tarjetas grandes y
 * llanas —Roles, Permisos, Tokens de integración, Bitácora de auditoría— cada una al recurso real.
 *
 * Gating admin-only (igual que los recursos que agrupa, todos AdminOnly): un supervisor no ve un hub vacío.
 * Solo presentación: cada tarjeta aparece si el usuario puede acceder al recurso destino (FilamentLink).
 */
final class AccessControlHub extends SectionHubPage
{
    use AdminOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-shield-check';

    // Banda de hubs (Ola 9, ver DispatchHub): lidera el grupo «Settings» (seguridad primero).
    protected static ?int $navigationSort = -14;

    protected static string $routePath = '/settings-access';

    public static function getNavigationLabel(): string
    {
        return __('Access & security');
    }

    public function getTitle(): string
    {
        return __('Access & security');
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
        return __('Access & security');
    }

    public function hubSubtitle(): string
    {
        return __('Who can do what: roles, permissions, machine credentials and the audit trail.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => RoleResource::class, 'label' => __('Roles'), 'description' => __('Role definitions and the permissions they grant.'), 'icon' => 'heroicon-o-user-group', 'tone' => 'primary'],
            ['class' => PermissionResource::class, 'label' => __('Permissions'), 'description' => __('The catalog of stable permission keys.'), 'icon' => 'heroicon-o-key'],
            ['class' => IntegrationTokenResource::class, 'label' => __('Integration tokens'), 'description' => __('Machine-to-machine credentials for integrations.'), 'icon' => 'heroicon-o-command-line'],
            ['class' => AuditLogResource::class, 'label' => __('Audit log'), 'description' => __('An append-only record of every sensitive action.'), 'icon' => 'heroicon-o-clipboard-document-list'],
        ]);
    }
}
