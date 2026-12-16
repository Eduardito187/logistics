<?php

declare(strict_types=1);

namespace App\Livewire;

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
 * Tabla nativa de Filament con los NODOS de la red (equivalente de datos del grafo de NetworkGraph). Antes era
 * una tabla HTML a mano dentro de un <details> «tabla accesible»; ahora es una tabla Filament con orden y
 * búsqueda reales, que además sirve de alternativa accesible al canvas. Datos a medida (`->records()`): la
 * página le pasa los nodos ya compuestos por el QueryBus; este componente solo presenta. Sin UUID visible.
 */
final class NetworkNodesTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    /**
     * Nodos ya compuestos por la página (código/label, tipo, estado, volumen, SLA). Forma primitiva.
     *
     * @var list<array<string, mixed>>
     */
    public array $nodes = [];

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->nodeRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('label')
                    ->label(__('Node'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('volume')
                    ->label(__('Volume'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('sla')
                    ->label(__('SLA'))
                    ->badge()
                    ->formatStateUsing(static fn (mixed $state): string => (string) __(ucfirst((string) $state)))
                    ->color(static fn (mixed $state): string => match (mb_strtolower((string) $state)) {
                        'ok', 'good', 'healthy' => 'success',
                        'warn', 'warning', 'at_risk' => 'warning',
                        'bad', 'breach', 'breached' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('label', 'asc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No nodes to show'))
            ->emptyStateIcon('heroicon-o-share');
    }

    public function render(): View
    {
        return view('livewire.network-nodes-table');
    }

    /**
     * Resuelve la página pedida por la tabla sobre los nodos recibidos: búsqueda, orden y paginación en
     * memoria. Clave estable por label.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function nodeRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->nodes);

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static function (array $row) use ($needle): bool {
                foreach (['label', 'type', 'status'] as $field) {
                    if (str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        $column = in_array($sortColumn, ['label', 'type', 'status', 'volume'], true) ? $sortColumn : 'label';
        $all = $all->sortBy($column, SORT_REGULAR, $sortDirection === 'desc')->values();

        $total = $all->count();

        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $records['node:'.hash('sha256', (string) ($row['label'] ?? ''))] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }
}
