<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Filament\Resources\StoreUserResource;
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
use Logistics\Access\Presentation\Filament\Resources\UserResource;
use Logistics\Fleet\Presentation\Filament\Resources\DriverResource;
use Logistics\Fleet\Presentation\Filament\Resources\HelperResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Directorio unificado de PERSONAS (CRM): choferes, ayudantes y usuarios son personas con roles distintos;
 * acá se ven y se gestionan como lo que son —personas— en un solo lugar. El DOMINIO sigue separado
 * (Driver/Helper/User son agregados distintos); lo que se unifica es la EXPERIENCIA del admin.
 *
 * Ahora es una TABLA nativa de Filament con datos a medida (`->records()`): las tres fuentes se fusionan en
 * memoria y la propia tabla da búsqueda, orden y paginación reales (antes era un listado armado a mano). Cada
 * fila enlaza a la ficha de su persona. SOLO lectura y tolerante; sin UUID visible; alcance de oficina.
 */
final class PersonnelDirectory extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.personnel-directory';

    // Fuera del menú: su hogar es el hub «Fleet & people» (FleetHub), que lo ofrece como tarjeta. No es
    // un ítem suelto del menú (declutter Ola 1); sigue alcanzable desde el hub y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Fleet & people');
    }

    public static function getNavigationLabel(): string
    {
        return 'Directorio';
    }

    public function getTitle(): string
    {
        return 'Directorio de personas';
    }

    /** Resumen por tipo como subtítulo (antes era una tira de KPIs hecha a mano). */
    public function getSubheading(): string
    {
        $c = $this->counts();

        return __(':drivers drivers · :helpers helpers · :users users', [
            'drivers' => $c['drivers'],
            'helpers' => $c['helpers'],
            'users' => $c['users'],
        ]);
    }

    /**
     * Accesos «gestionar» a las listas CRUD de cada rol, que ya NO viven en el menú (su hogar es este
     * Directorio). Así cada recurso demotado sigue alcanzable desde su sección de pertenencia, sin
     * ensuciar la navegación con un ítem por rol.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('manageDrivers')->label('Choferes')->icon('heroicon-o-identification')->color('gray')->url(DriverResource::getUrl('index')),
            Action::make('manageHelpers')->label('Ayudantes')->icon('heroicon-o-user-group')->color('gray')->url(HelperResource::getUrl('index')),
            Action::make('manageUsers')->label('Usuarios')->icon('heroicon-o-user')->color('gray')->url(UserResource::getUrl('index')),
            Action::make('manageStoreUsers')->label('Asignaciones de tienda')->icon('heroicon-o-building-storefront')->color('gray')->url(StoreUserResource::getUrl('index')),
        ];
    }

    /**
     * Tabla de personas con datos a medida: fusiona choferes, ayudantes y usuarios, y aplica búsqueda, orden
     * y paginación en memoria (no hay un único modelo Eloquent). Clave estable por tipo + nombre + contacto.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->peopleRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Person'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->color(fn (array $record): string => match ((string) ($record['tone'] ?? '')) {
                        'agent' => 'info',
                        'warning' => 'warning',
                        'positive' => 'success',
                        'danger' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('document')
                    ->label(__('ID document'))
                    ->placeholder('—'),
                TextColumn::make('contact')
                    ->label(__('Contact'))
                    ->placeholder('—')
                    ->icon('heroicon-m-at-symbol'),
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
            ->emptyStateHeading(__('No people yet'))
            ->emptyStateDescription(__('Drivers, helpers and users show up here as soon as they are registered.'))
            ->emptyStateIcon('heroicon-o-users');
    }

    /**
     * Resuelve la página pedida por la tabla: fusiona las tres fuentes (con la búsqueda ya aplicada en SQL),
     * ordena y pagina en memoria. Tolerante: ante cualquier error devuelve una página vacía.
     *
     * @return LengthAwarePaginator<string, array{name: string, type: string, tone: string, document: ?string, contact: ?string, active: bool, url: ?string}>
     */
    private function peopleRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->buildPeople(trim((string) $search)));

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
            $key = 'person:'.hash('sha256', $row['type'].'|'.$row['name'].'|'.((string) ($row['contact'] ?? '')));
            $records[$key] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Todas las personas (choferes + ayudantes + usuarios), con su tipo, contacto, estado y enlace a su
     * ficha, filtradas por la búsqueda. El orden fino lo aplica la tabla.
     *
     * @return list<array{name: string, type: string, tone: string, document: ?string, contact: ?string, active: bool, url: ?string}>
     */
    private function buildPeople(string $term): array
    {
        $out = [];

        foreach ($this->drivers($term) as $r) {
            $out[] = $r;
        }
        foreach ($this->helpers($term) as $r) {
            $out[] = $r;
        }
        foreach ($this->users($term) as $r) {
            $out[] = $r;
        }

        return $out;
    }

    /**
     * Conteos por tipo para el subtítulo.
     *
     * @return array{drivers: int, helpers: int, users: int}
     */
    private function counts(): array
    {
        try {
            return [
                'drivers' => DB::table('fleet_drivers')->count(),
                'helpers' => DB::table('fleet_helpers')->count(),
                'users' => DB::table('users')->count(),
            ];
        } catch (Throwable) {
            return ['drivers' => 0, 'helpers' => 0, 'users' => 0];
        }
    }

    /**
     * @return list<array{name: string, type: string, tone: string, document: ?string, contact: ?string, active: bool, url: ?string}>
     */
    private function drivers(string $term): array
    {
        try {
            $q = DB::table('fleet_drivers');
            if ($term !== '') {
                $like = $this->like($term);
                $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('national_id', 'ilike', $like)->orWhere('phone_primary', 'ilike', $like));
            }

            $out = [];
            foreach ($q->orderBy('name')->limit(200)->get(['id', 'name', 'national_id', 'phone_primary', 'active']) as $r) {
                $out[] = [
                    'name' => (string) $r->name,
                    'type' => 'Chofer',
                    'tone' => 'agent',
                    'document' => $this->str($r->national_id),
                    'contact' => $this->str($r->phone_primary),
                    'active' => (bool) $r->active,
                    'url' => $this->url(DriverResource::class, (string) $r->id),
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
    private function helpers(string $term): array
    {
        try {
            $q = DB::table('fleet_helpers');
            if ($term !== '') {
                $like = $this->like($term);
                $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('national_id', 'ilike', $like)->orWhere('phone', 'ilike', $like));
            }

            $out = [];
            foreach ($q->orderBy('name')->limit(200)->get(['id', 'name', 'national_id', 'phone', 'active']) as $r) {
                $out[] = [
                    'name' => (string) $r->name,
                    'type' => 'Ayudante',
                    'tone' => 'warning',
                    'document' => $this->str($r->national_id),
                    'contact' => $this->str($r->phone),
                    'active' => (bool) $r->active,
                    'url' => $this->url(HelperResource::class, (string) $r->id),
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
    private function users(string $term): array
    {
        try {
            $q = DB::table('users');
            if ($term !== '') {
                $like = $this->like($term);
                $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like));
            }

            // Primero la página de usuarios; luego sus roles acotados por id (no toda la tabla user_roles).
            $rows = $q->orderBy('name')->limit(200)->get(['id', 'name', 'email']);
            $roles = $this->userRoles(array_values($rows->pluck('id')->map(static fn ($id): int => (int) $id)->all()));

            $iamIds = $this->iamUserIdsByEmail(array_values($rows->pluck('email')->map(static fn ($e): string => strtolower((string) $e))->all()));

            $out = [];
            foreach ($rows as $r) {
                $role = $roles[(int) $r->id] ?? null;
                // La cuenta del backoffice (users, id numérico) NO es la cuenta IAM (access_users, UUID): se enlaza
                // a la ficha IAM solo si existe una con el mismo email; si no, al listado (nunca /users/{numérico}).
                $iamId = $iamIds[strtolower((string) $r->email)] ?? null;
                $out[] = [
                    'name' => (string) $r->name,
                    'type' => $role !== null ? 'Usuario · '.$this->roleLabel($role) : 'Usuario',
                    'tone' => 'positive',
                    'document' => null,
                    'contact' => $this->str($r->email),
                    'active' => true,
                    'url' => $iamId !== null ? $this->url(UserResource::class, $iamId) : $this->indexUrl(UserResource::class),
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Id IAM (UUID de access_users) por email en minúsculas, acotado a los emails de la página.
     *
     * @param  list<string>          $emails
     * @return array<string, string>
     */
    private function iamUserIdsByEmail(array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        try {
            $out = [];
            foreach (DB::table('access_users')->whereIn(DB::raw('lower(email)'), $emails)->get(['id', 'email']) as $r) {
                $out[strtolower((string) $r->email)] = (string) $r->id;
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /** @param class-string<\Filament\Resources\Resource> $resource */
    private function indexUrl(string $resource): ?string
    {
        try {
            return $resource::getUrl('index');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Rol (string) por id de usuario, acotado a los ids de la página (no toda la tabla user_roles).
     *
     * @param  list<int>          $userIds
     * @return array<int, string>
     */
    private function userRoles(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        try {
            $out = [];
            foreach (DB::table('user_roles')->whereIn('user_id', $userIds)->get(['user_id', 'role']) as $r) {
                $out[(int) $r->user_id] ??= (string) $r->role;
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /** Etiqueta legible del rol. */
    private function roleLabel(string $role): string
    {
        return match (strtolower($role)) {
            'admin', 'administrator' => 'Administrador',
            'supervisor' => 'Supervisor',
            'planificador', 'planner' => 'Planificador',
            'chofer', 'driver' => 'Chofer',
            'preparador', 'picker' => 'Preparador',
            'tienda', 'store' => 'Tienda',
            'transportista', 'carrier' => 'Transportista',
            default => ucfirst($role),
        };
    }

    /** Enlace tolerante a la ficha de un recurso (view → edit → index). @param class-string<\Filament\Resources\Resource> $resource */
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
