<?php

declare(strict_types=1);

namespace Logistics\Fleet\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Logistics\Fleet\Application\Query\ListExpiringDocuments\ListExpiringDocuments;
use Logistics\Fleet\Application\ReadModel\ExpiringDocumentView;
use Logistics\Fleet\Domain\Contract\DocumentExpiryPolicy;
use Logistics\Fleet\Domain\ValueObject\DocumentOwnerType;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\DriverModel;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\FleetDocumentModel;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\HelperModel;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\VehicleModel;
use Logistics\Fleet\Presentation\Filament\Resources\DocumentResource\Pages\CreateDocument;
use Logistics\Fleet\Presentation\Filament\Resources\DocumentResource\Pages\ListDocuments;
use Logistics\Fleet\Presentation\Filament\Resources\DocumentResource\Pages\ViewDocument;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Throwable;

/**
 * Resource de administración de documentos de flota (con vencimiento y archivo en S3).
 *
 * Filament usa FleetDocumentModel para LECTURA; el alta despacha RegisterDocument por el CommandBus. El
 * dueño (vehículo, chofer o ayudante) se elige con un select buscable cuyas opciones dependen del tipo
 * de dueño seleccionado, con datos reales. No se expone edición: un documento se registra y, si cambia,
 * se registra uno nuevo.
 *
 * Todo el texto visible va en inglés (regla 5 de CLAUDE.md).
 */
final class DocumentResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = FleetDocumentModel::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 64;

    // Fuera del menú: un documento PERTENECE a su dueño (vehículo / chofer / ayudante). Su hogar es la ficha
    // 360 de esa entidad (sección «Gestión» → «Documentos», acotada por owner), no una vista suelta. Los
    // vencimientos, además, se avisan en el CENTRO DE NOTIFICACIONES del header.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Fleet & people');
    }

    public static function getModelLabel(): string
    {
        return __('Document');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Documents');
    }

    /**
     * Indicador automático en la navegación: cuántos documentos (de las cuatro fuentes) están dentro de
     * la ventana de alerta —por vencer o ya vencidos— a la fecha de hoy. Reusa exactamente la consulta
     * ListExpiringDocuments con el umbral configurado, para que el badge y la alerta programada cuenten
     * lo mismo. Tolerante a fallos: nunca rompe la navegación.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = self::expiringSummary()['count'];

        return $count > 0 ? (string) $count : null;
    }

    /**
     * Rojo si hay algún documento ya vencido; ámbar si solo hay por vencer.
     */
    public static function getNavigationBadgeColor(): string
    {
        return self::expiringSummary()['expired'] ? 'danger' : 'warning';
    }

    /** Vida del caché del resumen de vencimientos (segundos). */
    private const EXPIRING_CACHE_TTL = 60;

    /**
     * Resumen del barrido de vencimientos de hoy (el badge y su color lo piden en la misma pintada):
     * cuántos documentos caen dentro de la ventana de alerta y si alguno ya venció. Se consulta por el
     * bus de consultas y degrada a cero ante cualquier error (no debe tumbar el panel por un problema de
     * lectura o de configuración).
     *
     * Se cachea en Valkey en su FORMA PRIMITIVA (array, nunca los ReadModels serializados; regla 7 de
     * CLAUDE.md) con TTL corto. Antes se memoizaba en una propiedad estática ("por request"), pero bajo
     * Octane el worker vive entre requests y esa estática serviría un conteo viejo indefinidamente
     * además de retener memoria; el caché con TTL se refresca solo (staleness ≤60s, aceptable para el
     * badge).
     *
     * @return array{count: int, expired: bool}
     */
    private static function expiringSummary(): array
    {
        /** @var array{count: int, expired: bool} */
        return Cache::remember(
            'admin:fleet-expiring-documents',
            self::EXPIRING_CACHE_TTL,
            static function (): array {
                try {
                    /** @var QueryBus $bus */
                    $bus = app(QueryBus::class);
                    $days = app(DocumentExpiryPolicy::class)->alertWindowDays();

                    /** @var list<ExpiringDocumentView> $views */
                    $views = $bus->ask(new ListExpiringDocuments($days));

                    $expired = false;
                    foreach ($views as $view) {
                        if ($view->expired) {
                            $expired = true;

                            break;
                        }
                    }

                    return ['count' => count($views), 'expired' => $expired];
                } catch (Throwable) {
                    return ['count' => 0, 'expired' => false];
                }
            },
        );
    }

    // Título legible del registro: el tipo de documento, nunca el UUID.
    protected static ?string $recordTitleAttribute = 'document_type';

    /**
     * Eager-load de los tres posibles dueños (vehículo, chofer, ayudante) para que el accesor
     * `ownerName` resuelva la etiqueta legible sin disparar N+1 por fila.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['ownerVehicle', 'ownerDriver', 'ownerHelper']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('owner_type')
                ->label(__('Owner type'))
                ->required()
                ->native(false)
                // `live` re-evalúa el select de dueño cuando cambia el tipo.
                ->live()
                // Al cambiar el tipo de dueño se limpia el dueño elegido (ya no aplica).
                ->afterStateUpdated(static function (Set $set): void {
                    $set('owner_id', null);
                })
                ->options(self::ownerTypeOptions()),

            Select::make('owner_id')
                ->label(__('Owner'))
                ->required()
                ->native(false)
                ->searchable()
                ->getSearchResultsUsing(static fn (string $search, Get $get): array => self::searchOwners((string) $get('owner_type'), $search))
                ->getOptionLabelUsing(static fn (?string $value, Get $get): ?string => self::ownerLabel((string) $get('owner_type'), (string) $value)),

            TextInput::make('document_type')
                ->label(__('Document type'))
                ->required()
                ->maxLength(50),

            DatePicker::make('expires_on')
                ->label(__('Expires on'))
                ->native(false)
                ->required()
                ->format('Y-m-d'),

            DatePicker::make('issued_on')
                ->label(__('Issued on'))
                ->native(false)
                ->format('Y-m-d'),

            FileUpload::make('file_path')
                ->label(__('File'))
                ->disk(self::documentsDisk())
                ->directory('fleet-documents')
                ->visibility('private')
                ->downloadable()
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png']),

            Textarea::make('note')
                ->label(__('Note'))
                ->maxLength(1000)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Al abrir desde una ficha 360 («Gestión de <entidad>» → ?vehicle/?driver/?helper=<id>), acota los
            // documentos a ese dueño (owner_type/owner_id). Reemplaza al deep-link ?tableFilters[...], que en
            // esta versión de Filament no hidrata el filtro desde la URL. Cubre los TRES dueños posibles.
            ->modifyQueryUsing(static function (Builder $query): Builder {
                foreach (['vehicle', 'driver', 'helper'] as $type) {
                    $id = request()->query($type);
                    if (is_string($id) && $id !== '') {
                        return $query->whereRaw('owner_type = ? and owner_id = ?', [$type, $id]);
                    }
                }

                return $query;
            })
            ->columns([
                TextColumn::make('owner_type')
                    ->label(__('Owner type'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(static fn (string $state): string => __(DocumentOwnerType::fromLoose($state)->label())),
                // Etiqueta legible del dueño (placa o nombre) vía el accesor `ownerName`, que lee las
                // relaciones ya eager-cargadas; no se consulta por fila.
                TextColumn::make('ownerName')
                    ->label(__('Owner'))
                    ->placeholder('—'),
                TextColumn::make('document_type')
                    ->label(__('Document type'))
                    ->searchable(),
                TextColumn::make('expires_on')
                    ->label(__('Expires on'))
                    ->date('Y-m-d')
                    ->sortable()
                    // Badge por vencimiento: rojo si ya venció, ámbar si vence pronto, verde si vigente.
                    ->badge()
                    ->color(static fn (?string $state): string => self::expiryColor($state)),
                // Indica si el documento tiene el archivo escaneado cargado en S3.
                TextColumn::make('file_path')
                    ->label(__('File'))
                    ->badge()
                    ->formatStateUsing(static fn (?string $state): string => self::hasFile($state) ? __('Attached') : __('Missing'))
                    ->color(static fn (?string $state): string => self::hasFile($state) ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('owner_type')
                    ->label(__('Owner type'))
                    ->native(false)
                    ->options(self::ownerTypeOptions()),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading(__('No documents yet'))
            ->emptyStateDescription(__('Documents you register for vehicles and people show up here. Use the "New" button to add your first one.'))
            ->emptyStateIcon('heroicon-o-document-text')
            ->defaultSort('expires_on');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('owner_type')
                ->label(__('Owner type'))
                ->badge()
                ->formatStateUsing(static fn (string $state): string => __(DocumentOwnerType::fromLoose($state)->label())),
            TextEntry::make('ownerName')
                ->label(__('Owner'))
                ->placeholder('—'),
            TextEntry::make('document_type')->label(__('Document type')),
            TextEntry::make('expires_on')
                ->label(__('Expires on'))
                ->date('Y-m-d')
                ->badge()
                ->color(static fn (?string $state): string => self::expiryColor($state)),
            TextEntry::make('issued_on')->label(__('Issued on'))->date('Y-m-d')->placeholder('—'),
            // Visor del archivo: enlace a una URL temporal firmada del disco S3 (los documentos son
            // privados). Abre el PDF o la imagen en una pestaña nueva; si no hay archivo, muestra guion.
            TextEntry::make('file_path')
                ->label(__('File'))
                ->placeholder('—')
                ->formatStateUsing(static fn (?string $state): ?string => self::hasFile($state) ? (string) __('Open file') : null)
                ->url(static fn (?string $state): ?string => self::fileUrl($state), shouldOpenInNewTab: true)
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('primary'),
            TextEntry::make('note')->label(__('Note'))->placeholder('—'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListDocuments::route('/'),
            'create' => CreateDocument::route('/create'),
            'view' => ViewDocument::route('/{record}'),
        ];
    }

    /**
     * Opciones del tipo de dueño con etiqueta en inglés (desde el enum del dominio).
     *
     * @return array<string, string>
     */
    public static function ownerTypeOptions(): array
    {
        $options = [];
        foreach (DocumentOwnerType::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * Busca posibles dueños reales según el tipo seleccionado (placas o nombres).
     *
     * @return array<string, string>
     */
    private static function searchOwners(string $ownerType, string $search): array
    {
        return match ($ownerType) {
            DocumentOwnerType::Vehicle->value => VehicleModel::query()
                ->where('plate', 'ilike', "%{$search}%")
                ->orderBy('plate')
                ->limit(50)
                ->pluck('plate', 'id')
                ->all(),
            DocumentOwnerType::Driver->value => DriverModel::query()
                ->where('name', 'ilike', "%{$search}%")
                ->orderBy('name')
                ->limit(50)
                ->pluck('name', 'id')
                ->all(),
            DocumentOwnerType::Helper->value => HelperModel::query()
                ->where('name', 'ilike', "%{$search}%")
                ->orderBy('name')
                ->limit(50)
                ->pluck('name', 'id')
                ->all(),
            default => [],
        };
    }

    /**
     * Color semántico del badge de vencimiento según cuánto falta para que el documento venza.
     *
     * Rojo (danger) si ya venció, ámbar (warning) si vence dentro de 30 días, verde (success) si sigue
     * vigente, gris si no hay fecha. La fecha llega como texto 'Y-m-d' (Postgres).
     */
    private static function expiryColor(?string $expiresOn): string
    {
        if ($expiresOn === null || $expiresOn === '') {
            return 'gray';
        }

        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn);
        if ($expiry === false) {
            return 'gray';
        }

        $today = new \DateTimeImmutable('today');
        if ($expiry < $today) {
            return 'danger';
        }

        $daysLeft = (int) $today->diff($expiry)->format('%a');

        return $daysLeft <= 30 ? 'warning' : 'success';
    }

    /**
     * Etiqueta real del dueño (placa o nombre) según su tipo.
     */
    private static function ownerLabel(string $ownerType, string $ownerId): ?string
    {
        return match ($ownerType) {
            DocumentOwnerType::Vehicle->value => VehicleModel::query()->whereKey($ownerId)->value('plate'),
            DocumentOwnerType::Driver->value => DriverModel::query()->whereKey($ownerId)->value('name'),
            DocumentOwnerType::Helper->value => HelperModel::query()->whereKey($ownerId)->value('name'),
            default => null,
        };
    }

    /**
     * Disco S3 donde se guardan los archivos de documentos (configurable por env).
     */
    private static function documentsDisk(): string
    {
        $disk = config('fleet.documents_disk');

        return is_string($disk) && $disk !== '' ? $disk : 'local';
    }

    /**
     * ¿El documento tiene archivo cargado?
     */
    private static function hasFile(?string $path): bool
    {
        return $path !== null && $path !== '';
    }

    /**
     * URL para ver/descargar el archivo del documento. Prefiere una URL temporal firmada (disco S3
     * privado, válida por 10 minutos); si el disco no soporta URLs temporales (p. ej. `local`), cae a la
     * URL pública del disco. Devuelve null si no hay archivo o si no se puede construir ninguna URL, para
     * que el visor no rompa la vista por un problema de almacenamiento.
     */
    private static function fileUrl(?string $path): ?string
    {
        if (!self::hasFile($path)) {
            return null;
        }

        /** @var string $path */
        $disk = Storage::disk(self::documentsDisk());

        try {
            return $disk->temporaryUrl($path, now()->addMinutes(10));
        } catch (Throwable) {
            // El disco no soporta URLs temporales: intenta una URL normal.
        }

        try {
            return $disk->url($path);
        } catch (Throwable) {
            return null;
        }
    }
}
