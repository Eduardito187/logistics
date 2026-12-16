<?php

declare(strict_types=1);

namespace App\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Component;
use Logistics\FleetOps\Application\Query\ListDueMaintenance\ListDueMaintenance;
use Logistics\FleetOps\Application\ReadModel\DueMaintenanceView;
use Logistics\FleetOps\Domain\ValueObject\MaintenanceType;
use Logistics\FleetOps\Domain\ValueObject\ServiceKind;
use Logistics\FleetOps\Presentation\Filament\Concerns\BuildsFleetMaintenanceActions;
use Logistics\FleetOps\Presentation\Filament\Support\VehiclePlates;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Tabla Filament anidada de mantenimientos VENCIDOS / por vencer, para el cockpit {@see
 * \Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard}. Antes era una tabla HTML a mano con
 * botones que montaban la acción de la página; ahora es una tabla Filament con orden/paginación reales y la
 * acción transaccional «Schedule order» POR FILA (despacha ScheduleMaintenance al bus CQRS, igual que antes,
 * vía {@see BuildsFleetMaintenanceActions}). Obtiene sus propios datos por el QueryBus para refrescarse sola
 * tras agendar. Texto visible en inglés (regla 5); sin UUID; la placa se resuelve desde fleet_vehicles.
 */
final class FleetDueMaintenanceTable extends Component implements HasActions, HasForms, HasTable
{
    use BuildsFleetMaintenanceActions;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    /** URL del índice del recurso de órdenes de mantenimiento (drill-down «View all»); null si no resuelve. */
    public ?string $ordersUrl = null;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->dueRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('vehicle')
                    ->label(__('Vehicle'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('service_kind')
                    ->label(__('Service'))
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('next_due_km')
                    ->label(__('Next due (km)'))
                    ->numeric()
                    ->placeholder('—')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('next_due_at')
                    ->label(__('Next due (date)'))
                    ->date('d M Y')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('current_odometer_km')
                    ->label(__('Current odometer'))
                    ->numeric()
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(static fn (array $record): string => ($record['overdue'] ?? false) ? __('Overdue') : __('Due soon'))
                    ->color(static fn (array $record): string => ($record['overdue'] ?? false) ? 'danger' : 'warning'),
            ])
            ->recordActions([
                Action::make('schedule')
                    ->label(__('Schedule order'))
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->color('warning')
                    ->modalHeading(__('Schedule maintenance order'))
                    ->modalSubmitActionLabel(__('Schedule'))
                    // fillForm() reemplaza los ->default() del schema, así que se repiten aquí junto al
                    // vehículo precargado desde la fila.
                    ->fillForm(fn (array $record): array => [
                        'vehicle_id' => (string) $record['vehicle_id'],
                        'type' => MaintenanceType::Preventive->value,
                        'scheduled_at' => now()->toDateTimeString(),
                    ])
                    ->schema($this->maintenanceFormSchema())
                    ->action(fn (array $data) => $this->dispatchScheduleMaintenance($data)),
            ])
            ->headerActions([
                Action::make('view_all_orders')
                    ->label(__('View all orders'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->link()
                    ->url(fn (): ?string => $this->ordersUrl)
                    ->visible(fn (): bool => $this->ordersUrl !== null),
            ])
            ->defaultSort('next_due_at', 'asc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('No maintenance due'))
            ->emptyStateDescription(__('Vehicles due or overdue for service show up here.'))
            ->emptyStateIcon('heroicon-o-wrench-screwdriver');
    }

    public function render(): View
    {
        return view('livewire.fleet-due-maintenance-table');
    }

    /**
     * Filas de mantenimiento vencido / por vencer (ListDueMaintenance), con búsqueda, orden y paginación en
     * memoria. `vehicle_id` viaja solo como dato de la acción (nunca se pinta). Tolerante: ante cualquier
     * error devuelve una página vacía. Clave estable por vehículo + servicio + vencimiento.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function dueRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->dueRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static function (array $row) use ($needle): bool {
                foreach (['vehicle', 'service_kind'] as $field) {
                    if (str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        $column = in_array($sortColumn, ['vehicle', 'service_kind', 'next_due_km', 'next_due_at'], true) ? $sortColumn : 'next_due_at';
        $all = $all->sortBy($column, SORT_REGULAR, $sortDirection === 'desc')->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $key = hash('sha256', ((string) $row['vehicle_id']).'|'.((string) $row['service_kind']).'|'.((string) ($row['next_due_at'] ?? '')).'|'.((string) ($row['next_due_km'] ?? '')));
            $records['due:'.$key] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Obtiene las filas crudas del QueryBus. Tolerante a fallos (tabla ausente, etc.): devuelve lista vacía.
     *
     * @return list<array{vehicle: string, vehicle_id: string, service_kind: string, next_due_km: int|null, next_due_at: string|null, current_odometer_km: int|null, overdue: bool}>
     */
    private function dueRows(): array
    {
        try {
            /** @var list<DueMaintenanceView> $due */
            $due = app(QueryBus::class)->ask(new ListDueMaintenance);
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($due as $item) {
            $rows[] = [
                'vehicle' => VehiclePlates::label($item->vehicleId) ?? '—',
                'vehicle_id' => $item->vehicleId,
                'service_kind' => __(ServiceKind::fromLoose($item->serviceKind)->label()),
                'next_due_km' => $item->nextDueKm,
                'next_due_at' => $item->nextDueAt,
                'current_odometer_km' => $item->currentOdometerKm,
                'overdue' => $item->overdue,
            ];
        }

        return $rows;
    }
}
