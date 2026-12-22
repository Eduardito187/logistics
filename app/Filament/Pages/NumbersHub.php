<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Hub de sección «Numbers»: la casa del frente de NÚMEROS (cómo vamos). En vez de volcar analítica, KPIs,
 * reportes, liquidaciones y reconciliación de stock como ítems sueltos, ofrece pocas TARJETAS grandes y
 * llanas que entran directo a cada tablero. Misma mentalidad que la home principal, aplicada a este frente.
 *
 * Solo presentación: cada tarjeta apunta a una página real y aparece si el usuario puede acceder.
 */
final class NumbersHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-pie';

    // Banda de hubs (Ola 9, ver DispatchHub): único hub del grupo «Numbers» → lidera en -14. Tras el rediseño
    // del menú (solo hubs en la barra), el KPI dashboard vive como tarjeta de este hub, no como ítem suelto;
    // el sort negativo se conserva como guarda del orden.
    protected static ?int $navigationSort = -14;

    protected static string $routePath = '/numbers-hub';

    public static function getNavigationLabel(): string
    {
        return __('Numbers');
    }

    public function getTitle(): string
    {
        return __('Numbers');
    }

    public static function getNavigationGroup(): string
    {
        return __('Numbers');
    }

    public function hubEyebrow(): string
    {
        return __('Numbers');
    }

    public function hubTitle(): string
    {
        return __('What numbers do you need?');
    }

    public function hubSubtitle(): string
    {
        return __('KPIs, analytics, reports, settlements and stock reconciliation — each on its own card.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => KpiDashboard::class, 'label' => __('KPI dashboard'), 'description' => __('Real values against versioned targets.'), 'icon' => 'heroicon-o-flag', 'tone' => 'primary'],
            ['class' => Analytics::class, 'label' => __('Operations analytics'), 'description' => __('Trends, load by status and delivery effectiveness.'), 'icon' => 'heroicon-o-chart-bar'],
            ['class' => Reports::class, 'label' => __('Reports'), 'description' => __('Download analytics with filters to CSV or print.'), 'icon' => 'heroicon-o-document-arrow-down'],
            ['class' => SettlementsCockpit::class, 'label' => __('Settlements'), 'description' => __('Carrier and seller settlements in one place.'), 'icon' => 'heroicon-o-document-currency-dollar'],
            ['class' => StockReconciliation::class, 'label' => __('Stock reconciliation'), 'description' => __('Physical versus logical stock by node.'), 'icon' => 'heroicon-o-scale'],
            ['class' => StockDriftPanel::class, 'label' => __('Stock drift'), 'description' => __('Actionable physical-versus-logical discrepancies by node.'), 'icon' => 'heroicon-o-arrows-right-left'],
        ]);
    }
}
