<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource;

/**
 * Listado de órdenes de servicio con SEGMENTOS por estado del ciclo (badges de conteo): Todas → Agendada →
 * En sitio → Resuelta → Reprogramada → Cancelada. Las etiquetas salen de
 * {@see ServiceOrderResource::statusOptions()} (misma fuente que la columna de estado).
 */
final class ListServiceOrders extends ListRecords
{
    protected static string $resource = ServiceOrderResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make(__('All'))->badge(ServiceOrderRecord::query()->count())];

        foreach (ServiceOrderResource::statusOptions() as $status => $label) {
            $tabs[$status] = $this->statusTab($label, $status);
        }

        return $tabs;
    }

    private function statusTab(string $label, string $status): Tab
    {
        return Tab::make($label)
            ->badge(ServiceOrderRecord::query()->where('status', $status)->count())
            ->modifyQueryUsing(static function (Builder $query) use ($status): Builder {
                /** @var Builder<ServiceOrderRecord> $query */
                return $query->where('status', $status);
            });
    }
}
