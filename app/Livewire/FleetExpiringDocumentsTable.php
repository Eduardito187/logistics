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
use Livewire\Component;
use Logistics\Fleet\Application\Query\ListExpiringDocuments\ListExpiringDocuments;
use Logistics\Fleet\Application\ReadModel\ExpiringDocumentView;
use Logistics\Fleet\Domain\ValueObject\FleetDocumentType;
use Logistics\Fleet\Presentation\Filament\Resources\DriverResource;
use Logistics\Fleet\Presentation\Filament\Resources\HelperResource;
use Logistics\Fleet\Presentation\Filament\Resources\VehicleResource;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Tabla Filament anidada de licencias y documentos por vencer o vencidos, para el cockpit {@see
 * \Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard}. SOLO lectura cross-context: lee el
 * contexto fleet por el QueryBus (ventana de 30 días); no duplica lógica de dominio. Antes era una tabla HTML
 * a mano; ahora es una tabla Filament con orden/búsqueda reales y un enlace «Open» por fila al recurso del
 * dueño (chofer / ayudante / vehículo). Texto visible en inglés (regla 5); sin UUID visible.
 */
final class FleetExpiringDocumentsTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->documentRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('threshold_label')
                    ->label(__('Status'))
                    ->badge()
                    ->color(static fn (array $record): string => match ($record['threshold'] ?? '') {
                        ExpiringDocumentView::THRESHOLD_EXPIRED => 'danger',
                        ExpiringDocumentView::THRESHOLD_DUE_SOON => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('owner_label')
                    ->label(__('Owner'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('owner_type_label')
                    ->label(__('Owner type'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('document_type_label')
                    ->label(__('Document'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('expires_on')
                    ->label(__('Expires on'))
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('Open'))
                    ->icon('heroicon-m-arrow-right')
                    ->iconPosition('after')
                    ->link()
                    ->url(fn (array $record): ?string => is_string($record['url'] ?? null) ? $record['url'] : null)
                    ->visible(fn (array $record): bool => is_string($record['url'] ?? null)),
            ])
            ->defaultSort('expires_on', 'asc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('No documents expiring'))
            ->emptyStateDescription(__('Licenses and documents due within 30 days show up here.'))
            ->emptyStateIcon('heroicon-o-document-check');
    }

    public function render(): View
    {
        return view('livewire.fleet-expiring-documents-table');
    }

    /**
     * Resuelve la página pedida: búsqueda, orden y paginación en memoria sobre los documentos por vencer.
     * Clave estable por dueño + tipo de documento + vencimiento.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function documentRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->documentRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static function (array $row) use ($needle): bool {
                foreach (['owner_label', 'document_type_label'] as $field) {
                    if (str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        $column = in_array($sortColumn, ['owner_label', 'document_type_label', 'expires_on'], true) ? $sortColumn : 'expires_on';
        $all = $all->sortBy($column, SORT_REGULAR, $sortDirection === 'desc')->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $key = hash('sha256', ((string) ($row['owner_label'] ?? '')).'|'.((string) ($row['document_type_label'] ?? '')).'|'.((string) ($row['expires_on'] ?? '')));
            $records['doc:'.$key] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Filas crudas de documentos por vencer (contexto fleet, ventana de 30 días), ordenadas de lo más
     * urgente a lo menos. Tolerante a fallos: devuelve lista vacía.
     *
     * @return list<array{threshold: string, threshold_label: string, owner_type_label: string, owner_label: string, document_type_label: string, expires_on: string, url: string|null}>
     */
    private function documentRows(): array
    {
        try {
            /** @var list<ExpiringDocumentView> $views */
            $views = app(QueryBus::class)->ask(new ListExpiringDocuments(30));
        } catch (Throwable) {
            return [];
        }

        $ref = new DateTimeImmutable('today');

        $rows = [];
        foreach ($views as $view) {
            $threshold = $view->thresholdAt($ref);
            $rows[] = [
                'threshold' => $threshold,
                'threshold_label' => $this->thresholdLabel($threshold),
                'owner_type_label' => $this->ownerTypeLabel($view->ownerType),
                'owner_label' => $view->ownerLabel !== '' ? $view->ownerLabel : '—',
                'document_type_label' => $this->documentTypeLabel($view->documentType),
                'expires_on' => $view->expiresOn,
                'url' => $this->ownerUrl($view->ownerType, $view->ownerId),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $order = [
                ExpiringDocumentView::THRESHOLD_EXPIRED => 0,
                ExpiringDocumentView::THRESHOLD_DUE_SOON => 1,
                ExpiringDocumentView::THRESHOLD_UPCOMING => 2,
            ];

            return [$order[$a['threshold']] ?? 3, $a['expires_on']]
                <=> [$order[$b['threshold']] ?? 3, $b['expires_on']];
        });

        return $rows;
    }

    private function thresholdLabel(string $threshold): string
    {
        return match ($threshold) {
            ExpiringDocumentView::THRESHOLD_EXPIRED => (string) __('Expired'),
            ExpiringDocumentView::THRESHOLD_DUE_SOON => (string) __('Due within 7 days'),
            default => (string) __('Due within 30 days'),
        };
    }

    private function ownerTypeLabel(string $ownerType): string
    {
        return match ($ownerType) {
            'driver' => (string) __('Driver'),
            'helper' => (string) __('Helper'),
            'vehicle' => (string) __('Vehicle'),
            default => $ownerType,
        };
    }

    /**
     * Etiqueta legible del tipo de documento: usa el enum conocido de flota y cae al valor crudo si es
     * un tipo libre no previsto.
     */
    private function documentTypeLabel(string $documentType): string
    {
        $known = FleetDocumentType::tryFromLoose($documentType);

        return $known !== null ? (string) __($known->label()) : $documentType;
    }

    /**
     * URL al recurso del dueño del documento; null si el tipo no tiene recurso o la ruta no resuelve.
     */
    private function ownerUrl(string $ownerType, string $ownerId): ?string
    {
        $resource = match ($ownerType) {
            'driver' => DriverResource::class,
            'helper' => HelperResource::class,
            'vehicle' => VehicleResource::class,
            default => null,
        };

        if ($resource === null) {
            return null;
        }

        try {
            return $resource::getUrl('view', ['record' => $ownerId]);
        } catch (Throwable) {
            return null;
        }
    }
}
