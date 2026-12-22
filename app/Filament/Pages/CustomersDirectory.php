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
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Directorio de clientes (Fase 4 CRM): la puerta de entrada al Cliente 360. Los clientes se derivan de sus
 * envíos (no hay modelo propio), así que la tabla se alimenta con datos a medida (Filament `->records()`):
 * búsqueda, orden y paginación REALES los resuelve la propia tabla, no un listado armado a mano. Cada fila
 * enlaza a la ficha 360 ({@see CustomerProfile}). Solo lectura y tolerante; alcance de oficina; sin UUID.
 */
final class CustomersDirectory extends Page implements HasActions, HasForms, HasTable
{
    use TuckedUnderHub;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 1;

    // Fuera del menú lateral (rediseño: solo hubs en la barra): su casa es la tarjeta «Customers» del hub
    // «Catalog & sales». Sigue accesible desde ahí y por el buscador ⌘K.
    protected static bool $shouldRegisterNavigation = false;

    // Vista estándar de página Filament: solo renderiza la tabla ({{ $this->table }}).
    protected string $view = 'filament.pages.customers-directory';

    public static function getNavigationGroup(): string
    {
        return __('Orders & customers');
    }

    public static function getNavigationLabel(): string
    {
        return 'Clientes';
    }

    public function getTitle(): string
    {
        return 'Clientes';
    }

    public function getSubheading(): string
    {
        return __('Customers derived from their shipments. Search, sort and open each 360 profile.');
    }

    /**
     * Tabla de clientes con datos a medida: cada fila es un cliente (agrupado por nombre) con su conteo de
     * envíos, teléfono y última actividad. La búsqueda, el orden y la paginación los aplica el closure sobre
     * la consulta agregada (no hay modelo Eloquent de cliente). Clave estable por nombre.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->customerRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Customer'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('shipments')
                    ->label(__('Shipments'))
                    ->badge()
                    ->color('gray')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('phone')
                    ->label(__('Phone'))
                    ->placeholder('—')
                    ->icon('heroicon-m-phone'),
                TextColumn::make('last')
                    ->label(__('Last activity'))
                    ->dateTime('d M Y')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('profile')
                    ->label(__('View profile'))
                    ->icon('heroicon-m-arrow-right')
                    ->iconPosition('after')
                    ->link()
                    ->url(fn (array $record): string => CustomerProfile::urlFor((string) $record['name'])),
            ])
            ->defaultSort('last', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No customers yet'))
            ->emptyStateDescription(__('Customers show up here as soon as they have shipments.'))
            ->emptyStateIcon('heroicon-o-user-group');
    }

    /**
     * Resuelve la página de clientes pedida por la tabla: aplica búsqueda, orden y paginación sobre la
     * consulta agregada de envíos. Tolerante: ante cualquier error devuelve una página vacía.
     *
     * @return LengthAwarePaginator<string, array{name: string, shipments: int, phone: ?string, last: ?string}>
     */
    private function customerRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        /** @var array<string, array{name: string, shipments: int, phone: ?string, last: ?string}> $records */
        $records = [];
        $total = 0;

        try {
            $base = DB::table('shipments')
                ->whereNotNull('customer_name')
                ->where('customer_name', '!=', '');

            $term = trim((string) $search);
            if ($term !== '') {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $base->where(function ($query) use ($like): void {
                    $query->where('customer_name', 'ilike', $like)
                        ->orWhere('customer_phone', 'ilike', $like)
                        ->orWhere('customer_document_id', 'ilike', $like);
                });
            }

            $total = (clone $base)->distinct()->count('customer_name');

            // Columna de orden (una de las permitidas) y dirección validada: nunca entra texto libre a la BD.
            $column = match ($sortColumn) {
                'name' => 'customer_name',
                'shipments' => 'shipments',
                default => 'last',
            };
            $direction = $sortDirection === 'asc' ? 'asc' : 'desc';

            $rows = $base->groupBy('customer_name')
                ->orderBy($column, $direction)
                ->forPage($page, $recordsPerPage)
                ->get([
                    'customer_name',
                    DB::raw('count(*) as shipments'),
                    DB::raw('max(customer_phone) as phone'),
                    DB::raw('max(created_at) as last'),
                ]);

            foreach ($rows as $row) {
                $name = (string) $row->customer_name;
                $records[$name] = [
                    'name' => $name,
                    'shipments' => (int) $row->shipments,
                    'phone' => is_string($row->phone) && $row->phone !== '' ? $row->phone : null,
                    'last' => is_string($row->last) ? $row->last : null,
                ];
            }
        } catch (\Throwable) {
            $records = [];
            $total = 0;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }
}
