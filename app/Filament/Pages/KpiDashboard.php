<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\Kpi\KpiBoard;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * KPI dashboard (OLA V / F9 — catálogo de KPIs con metas versionadas): one card per catalog KPI showing the
 * real value against its versioned target (settings key `kpi.<code>.target`), with an on-target / warning /
 * off badge and the day-over-day delta from the historical snapshots.
 *
 * Cockpit page (`.distrack-cockpit` layer): read-only, office scope (admin/supervisor) via {@see OfficeOnly}.
 * Targets are created/edited in the existing SettingVersionResource (versioned + history); this page never
 * writes. Never shows UUIDs. Admin text in English.
 */
final class KpiDashboard extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-flag';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.kpi-dashboard';

    public static function getNavigationGroup(): string
    {
        return __('Operations');
    }

    public static function getNavigationLabel(): string
    {
        return 'KPIs';
    }

    public function getTitle(): string
    {
        return 'KPI dashboard';
    }

    public function getHeading(): string
    {
        return '';
    }

    /**
     * KPI cards (real vs target + status + delta), composed by {@see KpiBoard}.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function cards(): array
    {
        return app(KpiBoard::class)->cards();
    }

    /**
     * Formatea un valor de KPI a texto según su unidad. Null → guion.
     */
    public function formatValue(?float $value, string $unit): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($unit) {
            'percent' => rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').'%',
            'currency_per_km' => 'Bs '.number_format($value, 2).' / km',
            default => (string) $value,
        };
    }

    /**
     * Etiqueta corta del estado para el badge.
     */
    public function statusLabel(?string $status): string
    {
        return match ($status) {
            'on_target' => 'On target',
            'warning' => 'Warning',
            'off' => 'Off target',
            default => 'No target',
        };
    }
}
