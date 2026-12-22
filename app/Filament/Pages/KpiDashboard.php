<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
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
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-flag';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.kpi-dashboard';

    // Fuera del menú lateral (rediseño: solo hubs en la barra): su casa es la tarjeta «KPI dashboard» del hub
    // «Numbers». Sigue accesible desde ahí y por el buscador ⌘K.
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationGroup(): string
    {
        return __('Numbers');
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
     * Specs normalizados de `dismac-charts` para esta página (VZ-002): un gráfico de barras agrupadas
     * «real vs meta» con los KPIs expresados en PORCENTAJE (misma unidad en un solo eje de valor). Los KPIs
     * de otra unidad (p. ej. costo por km) se omiten a propósito para no mezclar escalas. Clave del mapa =
     * id del contenedor en el Blade; valor = spec primitivo. Callable desde JS para streaming (VZ-005).
     *
     * @return array<string, array<string, mixed>>
     */
    public function chartSpecs(): array
    {
        $labels = [];
        $values = [];
        $targets = [];

        foreach ($this->cards() as $card) {
            if (($card['unit'] ?? null) !== 'percent' || !($card['has_target'] ?? false)) {
                continue;
            }
            if ($card['value'] === null) {
                continue;
            }
            $labels[] = (string) $card['label'];
            $values[] = round((float) $card['value'], 1);
            $targets[] = $card['target'] !== null ? round((float) $card['target'], 1) : null;
        }

        if ($labels === []) {
            return [];
        }

        return [
            'kpi-vs-target' => [
                'type' => 'bar',
                'title' => 'Value vs target',
                'subtitle' => 'Percentage KPIs · current value against versioned target',
                'ariaLabel' => 'Current value against versioned target for percentage KPIs',
                'categories' => $labels,
                'yUnit' => '%',
                'series' => [
                    ['name' => 'Value', 'data' => $values],
                    ['name' => 'Target', 'data' => $targets],
                ],
            ],
        ];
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
