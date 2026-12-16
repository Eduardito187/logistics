<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Presentation\Filament\Support\CustomsReadNames;
use Logistics\Customs\Presentation\Filament\Support\ImportCostEstimate;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Cockpit "Imports" (torre de control de importaciones, grupo Operations, patrón operaciones-primero como
 * InboundBoard/LastMileBoard). NO es un CRUD: es la sala de aduanas.
 *
 * Inteligencia DERIVADA de la proyección de lectura real (`BondedEntryRecord`): KPIs (en depósito, vencidas,
 * por vencer, nacionalizadas, landed cost estimado) y el detalle de las entradas EN DEPÓSITO. El detalle, que
 * antes eran cuatro tablas HTML armadas a mano (una por bucket de urgencia), ahora es UNA tabla nativa de
 * Filament con la urgencia como columna (badge) y orden/búsqueda/paginación reales. Texto visible en inglés
 * (regla 5); comentarios en español (regla 6); CERO UUID a la vista.
 *
 * NOTA: el costeo mostrado es una ESTIMACIÓN de los campos actuales (FOB + gastos de cabecera). Cuando el
 * dominio enriquezca tributos/landed cost oficial por línea, se reemplaza `ImportCostEstimate` sin tocar
 * la estructura de este tablero.
 */
final class ImportsCockpit extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-globe-americas';

    protected static ?int $navigationSort = 44;

    protected string $view = 'filament.pages.imports-cockpit';

    // Tucado: se alcanza desde el hub de sección InboundSupplyHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationLabel(): string
    {
        return __('Imports cockpit');
    }

    public function getTitle(): string
    {
        return __('Imports cockpit');
    }

    public function getSubheading(): string
    {
        return __('Bonded entries held in customs, by deadline urgency. Landed cost shown is an estimate.');
    }

    /**
     * Datos de los KPIs de cabecera (el detalle por entrada lo sirve la tabla Filament).
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'kpis' => $this->kpis($this->inBondEntries(), Carbon::today()),
            'generatedAt' => now(),
        ];
    }

    /**
     * Tabla del detalle en depósito (datos a medida): cada fila es una entrada con su urgencia, depósito,
     * proveedor, plazo, días al plazo, nº de líneas y costo estimado. Búsqueda, orden y paginación en memoria.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->bondedRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('urgency_label')
                    ->label(__('Urgency'))
                    ->badge()
                    ->color(fn (array $record): string => match ((string) ($record['urgency_key'] ?? '')) {
                        'overdue' => 'danger',
                        'due_7' => 'warning',
                        'due_30' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bonded_node')
                    ->label(__('Bonded warehouse'))
                    ->searchable(),
                TextColumn::make('supplier')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('deadline')
                    ->label(__('Deadline'))
                    ->sortable(),
                TextColumn::make('days_to_deadline')
                    ->label(__('Days to deadline'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('lines')
                    ->label(__('Lines'))
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('estimated')
                    ->label(__('Estimated landed cost'))
                    ->alignEnd(),
            ])
            ->defaultSort('days_to_deadline', 'asc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('Nothing in bond right now.'))
            ->emptyStateIcon('heroicon-o-globe-americas');
    }

    /**
     * Resuelve la página pedida por la tabla: arma las filas de las entradas en depósito, aplica búsqueda,
     * orden y paginación en memoria. Clave estable por referencia.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function bondedRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $today = Carbon::today();
        $all = Collection::make(array_map(fn (BondedEntryRecord $entry): array => $this->row($entry, $this->daysToDeadline($entry, $today)), $this->inBondEntries()));

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static function (array $row) use ($needle): bool {
                foreach (['reference', 'supplier', 'bonded_node'] as $field) {
                    if (str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        $column = in_array($sortColumn, ['reference', 'deadline', 'days_to_deadline'], true) ? $sortColumn : 'days_to_deadline';
        $all = $all->sortBy($column, SORT_REGULAR, $sortDirection === 'desc')->values();

        $total = $all->count();

        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $records['entry:'.hash('sha256', (string) ($row['reference'] ?? '').'|'.(string) ($row['deadline'] ?? ''))] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Entradas EN DEPÓSITO (proyección de lectura), ordenadas por plazo.
     *
     * @return list<BondedEntryRecord>
     */
    private function inBondEntries(): array
    {
        /** @var list<BondedEntryRecord> $entries */
        $entries = BondedEntryRecord::query()
            ->where('status', BondedEntryStatus::InBond->value)
            ->orderBy('deadline')
            ->get()
            ->all();

        return $entries;
    }

    /**
     * Indicadores de cabecera. El landed cost estimado se agrega POR MONEDA (una importación puede estar en
     * BOB y otra en USD; no se suman monedas distintas).
     *
     * @param  list<BondedEntryRecord>                                                                                           $inBond
     * @return array{in_bond: int, overdue: int, due_soon: int, nationalized: int, estimated_by_currency: array<string, string>}
     */
    private function kpis(array $inBond, Carbon $today): array
    {
        $overdue = 0;
        $dueSoon = 0;
        /** @var array<string, int> $estimatedByCurrency */
        $estimatedByCurrency = [];

        foreach ($inBond as $entry) {
            $days = $this->daysToDeadline($entry, $today);
            if ($days < 0) {
                $overdue++;
            } elseif ($days <= 7) {
                $dueSoon++;
            }

            $currency = (string) $entry->getAttribute('currency');
            $currency = $currency !== '' ? $currency : 'BOB';
            $estimatedByCurrency[$currency] = ($estimatedByCurrency[$currency] ?? 0) + $this->landedCents($entry);
        }

        $estimatedFormatted = [];
        foreach ($estimatedByCurrency as $currency => $cents) {
            $estimatedFormatted[$currency] = ImportCostEstimate::money($cents, $currency);
        }

        return [
            'in_bond' => count($inBond),
            'overdue' => $overdue,
            'due_soon' => $dueSoon,
            'nationalized' => BondedEntryRecord::query()->where('status', BondedEntryStatus::Nationalized->value)->count(),
            'estimated_by_currency' => $estimatedFormatted,
        ];
    }

    /**
     * Mapea una entrada a su fila legible del tablero. NUNCA expone el UUID: la referencia humana y los
     * nombres de depósito/proveedor resuelven por los helpers cacheados. Incluye la urgencia del plazo.
     *
     * @return array<string, mixed>
     */
    private function row(BondedEntryRecord $entry, int $days): array
    {
        $lines = $entry->getAttribute('lines');
        $currency = (string) $entry->getAttribute('currency');
        $currency = $currency !== '' ? $currency : 'BOB';

        [$urgencyKey, $urgencyLabel] = $this->urgency($days);

        return [
            'urgency_key' => $urgencyKey,
            'urgency_label' => $urgencyLabel,
            'reference' => (string) $entry->getAttribute('reference'),
            'bonded_node' => CustomsReadNames::nodeLabel((string) $entry->getAttribute('bonded_node_id')),
            'supplier' => CustomsReadNames::supplierLabel($entry->getAttribute('supplier_id') !== null ? (string) $entry->getAttribute('supplier_id') : null),
            'deadline' => $this->deadlineString($entry),
            'days_to_deadline' => $days,
            'lines' => is_array($lines) ? count($lines) : 0,
            'estimated' => ImportCostEstimate::money($this->landedCents($entry), $currency),
        ];
    }

    /**
     * Clave + etiqueta de urgencia según los días al plazo (el mismo semáforo que los buckets previos).
     *
     * @return array{0: string, 1: string}
     */
    private function urgency(int $days): array
    {
        return match (true) {
            $days < 0 => ['overdue', (string) __('Overdue')],
            $days <= 7 => ['due_7', (string) __('Due within 7 days')],
            $days <= 30 => ['due_30', (string) __('Due within 30 days')],
            default => ['later', (string) __('Later')],
        };
    }

    /**
     * Landed cost estimado (centavos) de una entrada, a partir de sus campos actuales.
     */
    private function landedCents(BondedEntryRecord $entry): int
    {
        return ImportCostEstimate::landedCents(
            $entry->getAttribute('lines'),
            (int) $entry->getAttribute('freight_cents'),
            (int) $entry->getAttribute('insurance_cents'),
            (int) $entry->getAttribute('clearance_cents'),
            (int) $entry->getAttribute('storage_cents'),
        );
    }

    /**
     * Días (con signo) desde hoy hasta el plazo del régimen; negativo si ya venció.
     */
    private function daysToDeadline(BondedEntryRecord $entry, Carbon $today): int
    {
        $deadline = $entry->getAttribute('deadline');
        if (!$deadline instanceof Carbon) {
            return 0;
        }

        return (int) $today->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);
    }

    private function deadlineString(BondedEntryRecord $entry): string
    {
        $deadline = $entry->getAttribute('deadline');

        return $deadline instanceof Carbon ? $deadline->format('Y-m-d') : '';
    }
}
