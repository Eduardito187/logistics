<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Filament\Pages\NetworkGraph;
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

/**
 * Tabla nativa de Filament con el FLUJO DE ESTADOS del seguimiento y sus conteos vivos (equivalente de datos
 * del diagrama de NetworkGraph). Antes era una tabla HTML a mano dentro de un <details> «tabla accesible»;
 * ahora es una tabla Filament con orden real, que además sirve de alternativa accesible al canvas. Datos a
 * medida (`->records()`): la página le pasa los estados ya compuestos por el QueryBus; solo presenta.
 */
final class TrackingStateFlowTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    /**
     * Estados del flujo ya compuestos por la página (code, count, initial, terminal). Forma primitiva.
     *
     * @var list<array<string, mixed>>
     */
    public array $states = [];

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->stateRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('state')
                    ->label(__('State'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('count')
                    ->label(__('Count'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('role')
                    ->label(__('Role'))
                    ->badge()
                    ->color(static fn (array $record): string => match ((string) ($record['role_key'] ?? '')) {
                        'start' => 'info',
                        'final' => 'success',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('count', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No states to show'))
            ->emptyStateIcon('heroicon-o-arrows-right-left');
    }

    public function render(): View
    {
        return view('livewire.tracking-state-flow-table');
    }

    /**
     * Resuelve la página pedida por la tabla sobre los estados recibidos: cada fila trae su etiqueta legible
     * (mapa de NetworkGraph) y su rol (inicio/final/en vuelo). Búsqueda, orden y paginación en memoria.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function stateRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $labels = NetworkGraph::stateLabels();

        $rows = [];
        foreach ($this->states as $state) {
            $code = (string) ($state['code'] ?? '');
            $isInitial = (bool) ($state['initial'] ?? false);
            $isTerminal = (bool) ($state['terminal'] ?? false);
            [$roleKey, $roleLabel] = match (true) {
                $isInitial => ['start', (string) __('Start')],
                $isTerminal => ['final', (string) __('Final')],
                default => ['in_flight', (string) __('In flight')],
            };

            $rows[] = [
                'state' => $labels[$code] ?? $code,
                'count' => (int) ($state['count'] ?? 0),
                'role' => $roleLabel,
                'role_key' => $roleKey,
            ];
        }

        $all = Collection::make($rows);

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['state'] ?? '')), $needle))->values();
        }

        $column = in_array($sortColumn, ['state', 'count'], true) ? $sortColumn : 'count';
        $all = $all->sortBy($column, SORT_REGULAR, $sortDirection === 'desc')->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $records['state:'.hash('sha256', (string) ($row['state'] ?? ''))] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }
}
