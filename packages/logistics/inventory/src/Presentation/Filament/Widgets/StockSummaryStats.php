<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Logistics\Inventory\Application\Query\GetInventorySummary\GetInventorySummary;
use Logistics\Inventory\Application\ReadModel\InventorySummaryView;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Tiles de cabecera del listado de stock on-hand: SKUs distintos, on-hand (disponible + reservado),
 * disponible/reservado y valor total del inventario. Lee el resumen por el QueryBus (ReadModel agregado en
 * SQL), nunca Infrastructure directo. Tolerante: ante cualquier fallo muestra ceros (la página no rompe).
 *
 * Todo texto visible en inglés vía __().
 */
final class StockSummaryStats extends StatsOverviewWidget
{
    // Cuatro tiles por fila: SKUs, on-hand, disponible, valor.
    protected int | array | null $columns = 4;

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $summary = $this->summary();

        return [
            Stat::make(__('Distinct SKUs'), number_format($summary->skus))
                ->description(__('Products with stock on hand'))
                ->descriptionIcon('heroicon-m-squares-2x2')
                ->color('primary'),

            Stat::make(__('On hand'), number_format($summary->onHand))
                ->description(__(':reserved reserved', ['reserved' => number_format($summary->reserved)]))
                ->descriptionIcon('heroicon-m-cube')
                ->color('gray'),

            Stat::make(__('Available'), number_format($summary->available))
                ->description(__('Not reserved, ready to promise'))
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make(__('Inventory value'), number_format($summary->valueCents / 100, 2).' '.$summary->currency)
                ->description(__('On-hand units at unit cost'))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('warning'),
        ];
    }

    /**
     * Resumen agregado del inventario. Degrada a ceros ante cualquier fallo de lectura.
     */
    private function summary(): InventorySummaryView
    {
        try {
            $summary = app(QueryBus::class)->ask(new GetInventorySummary);
        } catch (Throwable) {
            $summary = null;
        }

        if (!$summary instanceof InventorySummaryView) {
            return new InventorySummaryView(0, 0, 0, 0, 0, 'BOB');
        }

        return $summary;
    }
}
