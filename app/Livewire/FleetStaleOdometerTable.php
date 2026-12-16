<?php

declare(strict_types=1);

namespace App\Livewire;

use DateTimeImmutable;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Logistics\FleetOps\Presentation\Filament\Concerns\BuildsFleetMaintenanceActions;
use Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard;
use Throwable;

/**
 * Tabla Filament anidada de vehículos SIN lectura de odómetro reciente (o nunca), para el cockpit {@see
 * \Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard}. Proyección de SOLO presentación,
 * tolerante a tablas ausentes (patrón ReadsControlTowerData): si el esquema no existe devuelve una lista
 * vacía en vez de romper. Antes era una tabla HTML a mano; ahora es una tabla Filament con la acción
 * transaccional «Record odometer» POR FILA (despacha RecordOdometer al bus CQRS e invalida la proyección
 * cacheada, vía {@see BuildsFleetMaintenanceActions}). Texto visible en inglés (regla 5); sin UUID visible.
 */
final class FleetStaleOdometerTable extends Component implements HasActions, HasForms, HasTable
{
    use BuildsFleetMaintenanceActions;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    /** Días sin lectura de odómetro a partir de los cuales un vehículo se considera "atrasado". */
    private const ODOMETER_STALE_DAYS = 14;

    /** Vida del caché de las proyecciones de odómetro (segundos); el atraso se mide en días, 5 min sobra. */
    private const STALE_ODOMETER_TTL_SECONDS = 300;

    /** URL del índice del recurso de lecturas de odómetro (drill-down «View all»); null si no resuelve. */
    public ?string $readingsUrl = null;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->staleRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('vehicle')
                    ->label(__('Vehicle'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('last_read_at')
                    ->label(__('Last reading'))
                    ->date('d M Y')
                    ->placeholder(__('Never'))
                    ->sortable(),
                TextColumn::make('days_since')
                    ->label(__('Days since'))
                    ->badge()
                    ->placeholder('—')
                    ->color(static fn (array $record): string => ($record['days_since'] ?? null) === null ? 'danger' : 'warning')
                    ->alignEnd()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('record')
                    ->label(__('Record odometer'))
                    ->icon('heroicon-o-arrow-trending-up')
                    ->modalHeading(__('Record odometer reading'))
                    ->modalSubmitActionLabel(__('Record reading'))
                    // fillForm() reemplaza los ->default() del schema, así que se repite aquí la fecha junto
                    // al vehículo precargado desde la fila.
                    ->fillForm(fn (array $record): array => [
                        'vehicle_id' => (string) $record['vehicle_id'],
                        'read_at' => now()->toDateTimeString(),
                    ])
                    ->schema($this->odometerFormSchema())
                    ->action(fn (array $data) => $this->dispatchRecordOdometer($data)),
            ])
            ->headerActions([
                Action::make('view_all_readings')
                    ->label(__('View all readings'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->link()
                    ->url(fn (): ?string => $this->readingsUrl)
                    ->visible(fn (): bool => $this->readingsUrl !== null),
            ])
            ->defaultSort('days_since', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('Odometer readings up to date'))
            ->emptyStateDescription(__('Vehicles without a recent odometer reading show up here.'))
            ->emptyStateIcon('heroicon-o-arrow-trending-up');
    }

    public function render(): View
    {
        return view('livewire.fleet-stale-odometer-table');
    }

    /**
     * Resuelve la página pedida: búsqueda, orden y paginación en memoria sobre los vehículos atrasados.
     * Clave estable por vehículo. Los "nunca leído" (days_since null) van arriba al ordenar por antigüedad.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function staleRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->staleRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['vehicle'] ?? '')), $needle))->values();
        }

        if ($sortColumn === 'vehicle') {
            $all = $all->sortBy('vehicle', SORT_REGULAR, $sortDirection === 'desc')->values();
        } elseif ($sortColumn === 'last_read_at') {
            $all = $all->sortBy(static fn (array $row): string => (string) ($row['last_read_at'] ?? ''), SORT_REGULAR, $sortDirection === 'desc')->values();
        } else {
            // Por antigüedad (days_since); los "nunca" (null) van primero cuando es descendente.
            $descending = $sortDirection !== 'asc';
            $all = $all->sortBy(static fn (array $row): int => $row['days_since'] ?? PHP_INT_MAX, SORT_REGULAR, $descending)->values();
        }

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $records['stale:'.hash('sha256', (string) $row['vehicle_id'])] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Vehículos activos sin lectura de odómetro reciente (o nunca). Dos proyecciones de SOLO presentación
     * cacheadas en forma primitiva (regla 7). Tolerante a tablas ausentes: devuelve lista vacía.
     *
     * @return list<array{vehicle: string, vehicle_id: string, last_read_at: string|null, days_since: int|null}>
     */
    private function staleRows(): array
    {
        try {
            $threshold = now()->subDays(self::ODOMETER_STALE_DAYS);

            // Última lectura por vehículo (id → fecha ISO), para medir la antigüedad.
            /** @var array<string, string> $lastReads */
            $lastReads = Cache::remember(
                FleetCostDashboard::LAST_READS_CACHE_KEY,
                self::STALE_ODOMETER_TTL_SECONDS,
                static fn (): array => DB::table('fleetops_odometer_readings')
                    ->selectRaw('vehicle_id, MAX(read_at) as last_read_at')
                    ->groupBy('vehicle_id')
                    ->pluck('last_read_at', 'vehicle_id')
                    ->map(static fn ($value): string => (string) $value)
                    ->all(),
            );

            // Catálogo de vehículos activos (id → placa), acotado y cacheado para no releer toda la flota.
            /** @var array<string, string> $vehicles */
            $vehicles = Cache::remember(
                'fleet-cost:active-vehicles',
                self::STALE_ODOMETER_TTL_SECONDS,
                static fn (): array => DB::table('fleet_vehicles')
                    ->where('status', '!=', 'inactive')
                    ->orderBy('plate')
                    ->pluck('plate', 'id')
                    ->map(static fn ($plate): string => (string) $plate)
                    ->all(),
            );

            $rows = [];
            foreach ($vehicles as $vehicleId => $plate) {
                $vehicleId = (string) $vehicleId;
                $lastRaw = $lastReads[$vehicleId] ?? null;

                // Vehículo sin ninguna lectura: siempre es una excepción.
                if ($lastRaw === null) {
                    $rows[] = [
                        'vehicle' => $plate,
                        'vehicle_id' => $vehicleId,
                        'last_read_at' => null,
                        'days_since' => null,
                    ];

                    continue;
                }

                $lastAt = new DateTimeImmutable($lastRaw);

                // Solo las que superan el umbral de antigüedad entran al cockpit.
                if ($lastAt->getTimestamp() >= $threshold->getTimestamp()) {
                    continue;
                }

                $daysSince = (int) floor((time() - $lastAt->getTimestamp()) / 86400);

                $rows[] = [
                    'vehicle' => $plate,
                    'vehicle_id' => $vehicleId,
                    'last_read_at' => $lastAt->format('Y-m-d'),
                    'days_since' => $daysSince,
                ];
            }

            return $rows;
        } catch (Throwable) {
            return [];
        }
    }
}
