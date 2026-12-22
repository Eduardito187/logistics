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
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Logistics\Carriers\Presentation\Filament\Resources\CarrierResource;
use Logistics\Sellers\Presentation\Filament\Resources\SellerResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Directorio de SOCIOS COMERCIALES (CRM): transportistas y vendedores son terceros externos de la
 * plataforma; se ven y se gestionan juntos —como socios— en un solo lugar, con su tipo, documento (NIT),
 * estado y contacto, enlazando a la ficha de cada uno.
 *
 * Ahora es una TABLA nativa de Filament con datos a medida (`->records()`): las dos fuentes se fusionan en
 * memoria y la propia tabla da búsqueda, orden y paginación reales (antes era un listado armado a mano). SOLO
 * lectura, tolerante; sin UUID visible; alcance de oficina.
 */
final class PartnersDirectory extends Page implements HasActions, HasForms, HasTable
{
    use TuckedUnderHub;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 2;

    // Fuera del menú lateral (rediseño: solo hubs en la barra): su casa es la tarjeta «Business partners» del
    // hub «Catalog & sales». Sigue accesible desde ahí y por el buscador ⌘K.
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.partners-directory';

    public static function getNavigationGroup(): string
    {
        return __('Orders & customers');
    }

    public static function getNavigationLabel(): string
    {
        return 'Socios comerciales';
    }

    public function getTitle(): string
    {
        return 'Socios comerciales';
    }

    /** Resumen por tipo como subtítulo (antes era una tira de KPIs hecha a mano). */
    public function getSubheading(): string
    {
        $c = $this->counts();

        return __(':carriers carriers · :sellers sellers', [
            'carriers' => $c['carriers'],
            'sellers' => $c['sellers'],
        ]);
    }

    /**
     * Tabla de socios con datos a medida: fusiona transportistas y vendedores, y aplica búsqueda, orden y
     * paginación en memoria (no hay un único modelo Eloquent). Clave estable por tipo + nombre + documento.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->partnerRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Partner'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->color(fn (array $record): string => match ((string) ($record['tone'] ?? '')) {
                        'agent' => 'info',
                        'positive' => 'success',
                        'warning' => 'warning',
                        'danger' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('document')
                    ->label(__('Tax ID'))
                    ->placeholder('—'),
                TextColumn::make('contact')
                    ->label(__('Contact'))
                    ->placeholder('—')
                    ->icon('heroicon-m-user'),
                TextColumn::make('active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('profile')
                    ->label(__('View profile'))
                    ->icon('heroicon-m-arrow-right')
                    ->iconPosition('after')
                    ->link()
                    ->visible(fn (array $record): bool => is_string($record['url'] ?? null) && $record['url'] !== '')
                    ->url(fn (array $record): string => (string) $record['url']),
            ])
            ->defaultSort('name', 'asc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No partners yet'))
            ->emptyStateDescription(__('Carriers and sellers show up here as soon as they are registered.'))
            ->emptyStateIcon('heroicon-o-building-storefront');
    }

    /**
     * Resuelve la página pedida por la tabla: fusiona transportistas y vendedores (con la búsqueda ya
     * aplicada en SQL), ordena y pagina en memoria. Tolerante: ante error devuelve una página vacía.
     *
     * @return LengthAwarePaginator<string, array{name: string, type: string, tone: string, document: ?string, contact: ?string, active: bool, url: ?string}>
     */
    private function partnerRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $term = trim((string) $search);
        $all = Collection::make([...$this->carriers($term), ...$this->sellers($term)]);

        $column = in_array($sortColumn, ['name', 'type', 'document', 'contact', 'active'], true) ? $sortColumn : 'name';
        $descending = $sortDirection === 'desc';
        $all = $all->sortBy(
            static fn (array $row): string => mb_strtolower((string) ($row[$column] ?? '')),
            SORT_NATURAL,
            $descending,
        )->values();

        $total = $all->count();

        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $key = 'partner:'.hash('sha256', $row['type'].'|'.$row['name'].'|'.((string) ($row['document'] ?? '')));
            $records[$key] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Conteos por tipo para el subtítulo.
     *
     * @return array{carriers: int, sellers: int}
     */
    private function counts(): array
    {
        try {
            return [
                'carriers' => DB::table('carriers')->count(),
                'sellers' => DB::table('sellers')->count(),
            ];
        } catch (Throwable) {
            return ['carriers' => 0, 'sellers' => 0];
        }
    }

    /**
     * @return list<array{name: string, type: string, tone: string, document: ?string, contact: ?string, active: bool, url: ?string}>
     */
    private function carriers(string $term): array
    {
        try {
            $q = DB::table('carriers');
            if ($term !== '') {
                $like = $this->like($term);
                $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('tax_id', 'ilike', $like));
            }

            $out = [];
            foreach ($q->orderBy('name')->limit(200)->get(['id', 'name', 'tax_id', 'status']) as $r) {
                $out[] = [
                    'name' => (string) $r->name,
                    'type' => 'Transportista',
                    'tone' => 'agent',
                    'document' => $this->str($r->tax_id),
                    'contact' => null,
                    'active' => strtolower((string) $r->status) === 'active',
                    'url' => $this->url(CarrierResource::class, (string) $r->id),
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<array{name: string, type: string, tone: string, document: ?string, contact: ?string, active: bool, url: ?string}>
     */
    private function sellers(string $term): array
    {
        try {
            $q = DB::table('sellers');
            if ($term !== '') {
                $like = $this->like($term);
                $q->where(fn ($w) => $w->where('legal_name', 'ilike', $like)->orWhere('tax_id', 'ilike', $like)->orWhere('contact_name', 'ilike', $like));
            }

            $out = [];
            foreach ($q->orderBy('legal_name')->limit(200)->get(['id', 'legal_name', 'tax_id', 'status', 'contact_name', 'contact_phone']) as $r) {
                $contact = $this->str($r->contact_name) ?? $this->str($r->contact_phone);
                $out[] = [
                    'name' => (string) $r->legal_name,
                    'type' => 'Seller',
                    'tone' => 'positive',
                    'document' => $this->str($r->tax_id),
                    'contact' => $contact,
                    'active' => strtolower((string) $r->status) === 'active',
                    'url' => $this->url(SellerResource::class, (string) $r->id),
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /** Enlace tolerante a la ficha (view → edit → index). @param class-string<\Filament\Resources\Resource> $resource */
    private function url(string $resource, string $id): ?string
    {
        foreach (['view', 'edit'] as $page) {
            try {
                return $resource::getUrl($page, ['record' => $id]);
            } catch (Throwable) {
                // intenta la siguiente página
            }
        }

        try {
            return $resource::getUrl('index');
        } catch (Throwable) {
            return null;
        }
    }

    /** Patrón ILIKE escapado. */
    private function like(string $term): string
    {
        return '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
    }

    /** Normaliza a string no vacío o null. */
    private function str(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
