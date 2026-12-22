<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Logistics\Notifications\Application\Query\GetActionableDrift\GetActionableDrift;
use Logistics\Notifications\Application\ReadModel\DriftObservationView;
use Logistics\Replenishment\Presentation\Filament\Support\ReplenishmentReadNames;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page as ReadPage;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Panel de DRIFT de stock accionable (B4): tablero de SOLO lectura que lista las divergencias físico↔lógico
 * detectadas por nodo, resaltando cuáles necesitan revisión humana. Lee por el QueryBus
 * ({@see GetActionableDrift}); por defecto solo las ACCIONABLES, con un toggle para auditar todas.
 *
 * El nodo se muestra por NOMBRE (helper de reabastecimiento, nunca UUID); la severidad se deriva de la
 * proporción de SKUs divergentes para colorear/ordenar sin recalcular. Tabla nativa de Filament
 * (orden y paginación reales). Texto visible en inglés (regla 5); alcance de oficina ({@see OfficeOnly}).
 */
final class StockDriftPanel extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected string $view = 'filament.pages.stock-drift-panel';

    /** true = solo las observaciones accionables; false = todas (incluidas las informativas) para auditar. */
    public bool $onlyActionable = true;

    // Tucado: se alcanza desde el hub de sección NumbersHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Numbers');
    }

    public static function getNavigationSort(): int
    {
        return 34;
    }

    public static function getNavigationLabel(): string
    {
        return __('Stock drift');
    }

    public function getTitle(): string
    {
        return __('Stock drift');
    }

    public function getSubheading(): string
    {
        return __('Physical versus logical stock discrepancies by node that need review.');
    }

    /**
     * Acción de cabecera: alterna entre ver solo las observaciones accionables y verlas todas.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleScope')
                ->label(fn (): string => $this->onlyActionable ? __('Show all') : __('Only actionable'))
                ->icon(fn (): string => $this->onlyActionable ? 'heroicon-o-eye' : 'heroicon-o-funnel')
                ->color('gray')
                ->action(function (): void {
                    $this->onlyActionable = !$this->onlyActionable;
                }),
        ];
    }

    /**
     * Tabla del detalle (datos a medida de GetActionableDrift): toma las observaciones ya recortadas en SQL y
     * aplica orden (severidad/discrepancias/frescura) y paginación en memoria. Clave estable por nodo + fecha.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->driftRecords($page, $recordsPerPage, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('node_id')
                    ->label(__('Node'))
                    // El nodo se muestra por su nombre legible; nunca el UUID.
                    ->formatStateUsing(static fn (mixed $state): string => ReplenishmentReadNames::nodeLabel((string) $state))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('discrepancies')
                    ->label(__('Discrepancies'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('checked_skus')
                    ->label(__('Checked SKUs'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('ratio')
                    ->label(__('Drift ratio'))
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(static fn (mixed $state): string => number_format((float) $state * 100, 1).'%'),
                TextColumn::make('severity')
                    ->label(__('Severity'))
                    ->badge()
                    ->color(static fn (mixed $state): string => match ((string) $state) {
                        'high' => 'danger',
                        'medium' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(static fn (mixed $state): string => self::severityLabel((string) $state)),
                TextColumn::make('actionable')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(static fn (mixed $state): string => $state ? __('Actionable') : __('Informational'))
                    ->color(static fn (mixed $state): string => $state ? 'danger' : 'gray'),
                TextColumn::make('detected_at')
                    ->label(__('Detected at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('detected_at', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(fn (): string => $this->onlyActionable
                ? __('No actionable drift right now.')
                : __('No drift observations recorded yet.'))
            ->emptyStateDescription(__('Stock drift observations appear here as the reconciliation job records them.'))
            ->emptyStateIcon('heroicon-o-arrows-right-left');
    }

    /**
     * Observaciones de drift ya recortadas por SQL, memoizadas por request (un solo viaje al QueryBus por
     * render). Deriva la severidad de la proporción. Tolerante a fallos de lectura: devuelve lista vacía.
     *
     * @return list<array{node_id: string, discrepancies: int, checked_skus: int, ratio: float, actionable: bool, severity: string, detected_at: string}>
     */
    #[Computed]
    public function driftRows(): array
    {
        try {
            /** @var ReadPage<DriftObservationView> $pageResult */
            $pageResult = app(QueryBus::class)->ask(new GetActionableDrift(
                limit: 1000,
                offset: 0,
                onlyActionable: $this->onlyActionable,
            ));
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($pageResult->items as $view) {
            $rows[] = [
                'node_id' => $view->nodeId,
                'discrepancies' => $view->discrepancies,
                'checked_skus' => $view->checkedSkus,
                'ratio' => $view->ratio,
                'actionable' => $view->actionable,
                'severity' => self::severityFromRatio($view->ratio),
                'detected_at' => $view->detectedAt,
            ];
        }

        return $rows;
    }

    /**
     * Resuelve la página pedida por la tabla sobre las observaciones ya leídas: orden por las columnas
     * numéricas / severidad / fecha, y paginación en memoria.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function driftRecords(int $page, int $recordsPerPage, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->driftRows());

        $sortable = ['node_id', 'discrepancies', 'checked_skus', 'ratio', 'severity', 'detected_at'];
        $column = in_array($sortColumn, $sortable, true) ? $sortColumn : 'detected_at';
        $descending = $sortDirection === null ? true : ($sortDirection === 'desc');
        $all = $all->sortBy($column, SORT_REGULAR, $descending)->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $key = 'drift:'.hash('sha256', (string) ($row['node_id'] ?? '').'|'.(string) ($row['detected_at'] ?? ''));
            $records[$key] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /** Deriva una severidad legible de la proporción de SKUs divergentes (para color/orden). */
    private static function severityFromRatio(float $ratio): string
    {
        return match (true) {
            $ratio >= 0.25 => 'high',
            $ratio >= 0.10 => 'medium',
            default => 'low',
        };
    }

    /** Etiqueta legible de la severidad. */
    private static function severityLabel(string $severity): string
    {
        return match ($severity) {
            'high' => __('High'),
            'medium' => __('Medium'),
            default => __('Low'),
        };
    }
}
