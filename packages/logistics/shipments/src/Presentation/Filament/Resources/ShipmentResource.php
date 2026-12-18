<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Filament\Resources;

use App\Filament\Pages\CustomerProfile;
use App\Filament\Support\TableCsvExport;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\PlanningOffice;
use Logistics\Shared\Presentation\Filament\Concerns\ScopesToUserCity;
use Logistics\Shared\Presentation\Filament\ImageFallback;
use Logistics\Shipments\Application\Command\GeocodeShipmentAddress\GeocodeShipmentAddress;
use Logistics\Shipments\Application\Command\RescheduleShipmentDelivery\RescheduleShipmentDelivery;
use Logistics\Shipments\Application\Query\CheckShipmentScope\CheckShipmentScope;
use Logistics\Shipments\Application\ReadModel\ShipmentScopeDecision;
use Logistics\Shipments\Domain\ValueObject\ShipmentStatus;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentLineRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource\Pages\EditShipment;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource\Pages\ListShipments;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource\Pages\ViewShipment;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource\RelationManagers\LinesRelationManager;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource\RelationManagers\UnitsRelationManager;
use Logistics\Shipments\Presentation\Http\Support\ScopeActorResolver;

/**
 * Admin de pedidos recibidos: ver/editar los datos administrables y re-geocodificar la dirección.
 *
 * Nota de arquitectura: Filament opera sobre el modelo Eloquent (ShipmentRecord) por diseño del
 * framework. Las ESCRITURAS de negocio (re-geocodificar) se despachan por el CommandBus para
 * respetar el flujo Presentation → Application (transacción + outbox); la edición directa se limita
 * a campos administrativos. Cada texto visible va en inglés (regla CLAUDE.md #5).
 *
 * Roles: administrador y supervisor operan el recurso completo. El planificador lo ve en SOLO LECTURA (no
 * edita, no re-geocodifica, no recibe ni importa pedidos); su única escritura es reprogramar la entrega de
 * un pedido puntual, y solo si el pedido está dentro de su alcance por ciudad (regla de CheckShipmentScope).
 */
final class ShipmentResource extends Resource
{
    use PlanningOffice;
    use ScopesToUserCity;

    protected static ?string $model = ShipmentRecord::class;

    protected static ?int $navigationSort = 10;

    /**
     * Alcance por ciudad: el planificador (y el preparador) solo ven los pedidos de su ciudad, en la lista,
     * en la ficha, en la búsqueda global y por enlace directo (uno de otra ciudad responde 404). Para
     * administrador y supervisor la consulta queda igual.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        self::scopeShipmentsToUserCity($query);

        return $query;
    }

    public static function getNavigationLabel(): string
    {
        return __('Shipments');
    }

    public static function getModelLabel(): string
    {
        return __('Shipment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Shipments');
    }

    /**
     * Título humano del pedido para buscador global y encabezados: "fuente · referencia — destinatario",
     * nunca el UUID crudo (regla de datos legibles del admin).
     */
    public static function getRecordTitle(?Model $record): ?string
    {
        if (!$record instanceof ShipmentRecord) {
            return null;
        }

        $source = self::sources()[$record->source] ?? $record->source;

        return "{$source} · {$record->external_id} — {$record->customer_name}";
    }

    /**
     * Atributos sobre los que busca el buscador global: referencia y destinatario (campos humanos).
     *
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['external_id', 'customer_name'];
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-inbox-arrow-down';
    }

    // Tucado: se alcanza desde el hub de sección DispatchHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    /**
     * Fuentes de origen del pedido. Las claves (valores del enum OrderSource) quedan crudas; solo las
     * etiquetas visibles pasan por __() para poder traducirse.
     *
     * @return array<string, string>
     */
    private static function sources(): array
    {
        return [
            'SAP' => __('SAP'),
            'MAGENTO' => __('Magento'),
            'STORE' => __('Store'),
            'MANUAL' => __('Manual'),
            'EXCEL' => __('Excel'),
        ];
    }

    /**
     * Niveles de confianza de la dirección. Las claves (enum AddressConfidenceLevel) quedan crudas;
     * solo las etiquetas visibles pasan por __().
     *
     * @return array<string, string>
     */
    private static function confidenceLevels(): array
    {
        return [
            'HIGH' => __('High'),
            'MEDIUM' => __('Medium'),
            'LOW' => __('Low'),
        ];
    }

    /**
     * Estados del ciclo de vida. Las claves (valores del enum ShipmentStatus) quedan crudas; solo las
     * etiquetas visibles pasan por __().
     *
     * @return array<string, string>
     */
    private static function statuses(): array
    {
        return [
            'RECEIVED' => __('Received'),
            'PLANNED' => __('Planned'),
            'IN_EXECUTION' => __('In execution'),
            'DELIVERED' => __('Delivered'),
            'FAILED' => __('Failed'),
            'CANCELLED' => __('Cancelled'),
        ];
    }

    /**
     * Niveles de servicio. Las claves (valores del enum ServiceLevel) quedan crudas; solo las etiquetas
     * visibles pasan por __().
     *
     * @return array<string, string>
     */
    private static function serviceLevels(): array
    {
        return [
            'standard' => __('Standard'),
            'express' => __('Express'),
            'same_day' => __('Same day'),
        ];
    }

    /**
     * Monto del COD legible (monto · moneda) a partir de los centavos, o null si el envío no es
     * contra-entrega.
     */
    private static function codLabel(ShipmentRecord $record): ?string
    {
        if ($record->cod_amount_cents === null) {
            return null;
        }

        $amount = number_format($record->cod_amount_cents / 100, 2);

        return $amount.' '.($record->cod_currency ?? 'BOB');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('external_id')
                ->label(__('External reference'))
                ->disabled()
                ->dehydrated(false),
            Select::make('source')
                ->label(__('Source'))
                ->options(self::sources())
                ->native(false)
                ->disabled()
                ->dehydrated(false),
            Select::make('status')
                ->label(__('Status'))
                ->options(self::statuses())
                ->native(false)
                ->disabled()
                ->dehydrated(false),
            TextInput::make('customer_name')
                ->label(__('Customer name'))
                ->required()
                ->maxLength(255),
            TextInput::make('customer_document_id')
                ->label(__('Identity document'))
                ->maxLength(40),
            TextInput::make('customer_phone')
                ->label(__('Phone'))
                ->tel()
                ->maxLength(40),
            TextInput::make('customer_email')
                ->label(__('Email'))
                ->email()
                ->maxLength(180),
            Textarea::make('address_text')
                ->label(__('Delivery address'))
                ->required()
                ->rows(2)
                ->maxLength(1000),
            Textarea::make('address_reference')
                ->label(__('Address reference'))
                ->rows(2)
                ->maxLength(1000),
            TextInput::make('lat')
                ->label(__('Latitude'))
                ->numeric()
                ->minValue(-90)
                ->maxValue(90),
            TextInput::make('lng')
                ->label(__('Longitude'))
                ->numeric()
                ->minValue(-180)
                ->maxValue(180),
            TextInput::make('address_confidence')
                ->label(__('Address confidence score'))
                ->disabled()
                ->dehydrated(false),
            TextInput::make('address_confidence_level')
                ->label(__('Address confidence level'))
                ->disabled()
                ->dehydrated(false),
        ]);
    }

    /**
     * Vista de detalle del pedido: cada dato legible y enlazado. Resumen del pedido, cliente, dirección
     * completa con su score, mapa de la ubicación de entrega (Leaflet + OpenStreetMap), líneas de
     * producto (con imagen y precio) y el historial de otros pedidos del mismo cliente. El texto
     * visible completo va en inglés dentro de __() (regla 5 de CLAUDE.md).
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Order summary'))
                ->icon('heroicon-o-inbox-arrow-down')
                ->schema([
                    TextEntry::make('external_id')
                        ->label(__('External reference'))
                        ->copyable(),
                    TextEntry::make('source')
                        ->label(__('Source'))
                        ->badge()
                        ->formatStateUsing(static fn (string $state): string => self::sources()[$state] ?? $state),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->formatStateUsing(static fn (string $state): string => self::statuses()[$state] ?? $state)
                        ->color(static fn (string $state): string => match ($state) {
                            'DELIVERED' => 'success',
                            'IN_EXECUTION', 'PLANNED' => 'info',
                            'FAILED', 'CANCELLED' => 'danger',
                            default => 'gray',
                        }),
                    TextEntry::make('service_level')
                        ->label(__('Service level'))
                        ->badge()
                        ->formatStateUsing(static fn (string $state): string => self::serviceLevels()[$state] ?? $state)
                        // Express y same day se resaltan (prioritarios); estándar en gris.
                        ->color(static fn (string $state): string => match ($state) {
                            'same_day' => 'danger',
                            'express' => 'warning',
                            default => 'gray',
                        }),
                    TextEntry::make('cod_amount_cents')
                        ->label(__('Cash on delivery'))
                        ->badge()
                        ->color('success')
                        ->state(static fn (ShipmentRecord $record): ?string => self::codLabel($record))
                        ->placeholder(__('Not cash on delivery')),
                    TextEntry::make('created_at')
                        ->label(__('Received at'))
                        ->dateTime()
                        ->placeholder('—'),
                ])
                // Columnas que se adaptan al ancho: 1 en móvil, 2 en tablet, 4 en escritorio.
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4]),

            Section::make(__('Customer'))
                ->icon('heroicon-o-user')
                ->description(__('Basic customer details on this order.'))
                ->schema([
                    TextEntry::make('customer_name')
                        ->label(__('Customer name'))
                        ->icon('heroicon-o-user')
                        ->weight('bold')
                        ->url(static fn (ShipmentRecord $record): string => CustomerProfile::getUrl(['customer' => $record->customer_name]))
                        ->openUrlInNewTab()
                        ->color('primary'),
                    TextEntry::make('customer_document_id')
                        ->label(__('Identity document'))
                        ->icon('heroicon-o-identification')
                        ->copyable()
                        ->placeholder('—'),
                    TextEntry::make('customer_phone')
                        ->label(__('Phone'))
                        ->icon('heroicon-o-phone')
                        ->copyable()
                        ->url(static fn (ShipmentRecord $record): ?string => $record->customer_phone !== null ? 'tel:'.$record->customer_phone : null)
                        ->placeholder('—'),
                    TextEntry::make('customer_email')
                        ->label(__('Email'))
                        ->icon('heroicon-o-envelope')
                        ->copyable()
                        ->url(static fn (ShipmentRecord $record): ?string => $record->customer_email !== null ? 'mailto:'.$record->customer_email : null)
                        ->placeholder('—'),
                    TextEntry::make('customer_profile_link')
                        ->hiddenLabel()
                        ->state(__('View full profile'))
                        ->badge()
                        ->icon('heroicon-o-identification')
                        ->color('primary')
                        ->url(static fn (ShipmentRecord $record): string => CustomerProfile::getUrl(['customer' => $record->customer_name]))
                        ->openUrlInNewTab()
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4]),

            Section::make(__('Delivery address'))
                ->icon('heroicon-o-map-pin')
                ->schema([
                    TextEntry::make('address_text')
                        ->label(__('Delivery address'))
                        ->icon('heroicon-o-map-pin')
                        ->columnSpanFull(),
                    TextEntry::make('address_reference')
                        ->label(__('Address reference'))
                        ->placeholder('—')
                        ->columnSpanFull(),
                    TextEntry::make('lat')
                        ->label(__('Latitude'))
                        ->placeholder('—'),
                    TextEntry::make('lng')
                        ->label(__('Longitude'))
                        ->placeholder('—'),
                    TextEntry::make('address_confidence')
                        ->label(__('Address confidence'))
                        ->badge()
                        ->formatStateUsing(static fn (int | string $state, ShipmentRecord $record): string => "{$state} · ".(self::confidenceLevels()[$record->address_confidence_level] ?? $record->address_confidence_level))
                        ->color(static fn (ShipmentRecord $record): string => match ($record->address_confidence_level) {
                            'HIGH' => 'success',
                            'MEDIUM' => 'warning',
                            default => 'danger',
                        }),
                ])
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4]),

            Section::make(__('Delivery slot'))
                ->icon('heroicon-o-calendar-days')
                ->schema([
                    TextEntry::make('delivery_date')
                        ->label(__('Delivery date'))
                        ->placeholder(__('Not scheduled')),
                    TextEntry::make('delivery_window_start')
                        ->label(__('Window start'))
                        ->placeholder('—'),
                    TextEntry::make('delivery_window_end')
                        ->label(__('Window end'))
                        ->placeholder('—'),
                ])
                ->columns(['default' => 1, 'sm' => 3]),

            Section::make(__('Delivery location'))
                ->icon('heroicon-o-map')
                ->schema([
                    ViewEntry::make('delivery_map')
                        ->hiddenLabel()
                        ->view('logistics-shipments::filament.shipment-delivery-map'),
                ]),

            Section::make(__('Order lines'))
                ->icon('heroicon-o-shopping-bag')
                ->schema([
                    RepeatableEntry::make('lines')
                        ->hiddenLabel()
                        ->schema([
                            ImageEntry::make('product_image_url')
                                ->label(__('Image'))
                                ->square()
                                ->imageSize(56)
                                ->checkFileExistence(false)
                                // Sin URL → placeholder; URL externa que responde 404 → onerror la cambia
                                // por el placeholder. Nunca una imagen rota ni un hueco en blanco.
                                ->defaultImageUrl(ImageFallback::placeholder('box'))
                                ->extraImgAttributes(ImageFallback::onError('box')),
                            TextEntry::make('sku')
                                ->label(__('SKU')),
                            TextEntry::make('product_name')
                                ->label(__('Product name')),
                            TextEntry::make('unit_price')
                                ->label(__('Unit price'))
                                ->money(static fn (ShipmentLineRecord $record): string => $record->unit_price_currency ?? 'BOB')
                                ->placeholder('—'),
                            TextEntry::make('quantity')
                                ->label(__('Quantity'))
                                ->numeric(),
                        ])
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5]),
                ]),

            Section::make(__('Other orders from this customer'))
                ->icon('heroicon-o-clock')
                ->collapsible()
                ->schema([
                    ViewEntry::make('customer_orders')
                        ->hiddenLabel()
                        ->view('logistics-shipments::filament.shipment-customer-orders'),
                ]),
        ]);
    }

    /**
     * Otros pedidos del mismo cliente (mismo customer_name), excluyendo el actual, para armar el
     * historial enlazado en la vista de detalle. Se limita y ordena por fecha de recepción descendente.
     * Respeta el alcance por ciudad: un usuario acotado solo ve los de su ciudad.
     *
     * @return Collection<int, ShipmentRecord>
     */
    public static function otherOrdersFor(ShipmentRecord $record): Collection
    {
        $query = ShipmentRecord::query()
            ->where('customer_name', $record->customer_name)
            ->whereKeyNot($record->getKey());
        self::scopeShipmentsToUserCity($query);

        return $query
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('external_id')
                    ->label(__('External reference'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('source')
                    ->label(__('Source'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => self::sources()[$state] ?? $state)
                    ->sortable()
                    // Mobile: secundaria; en el teléfono bastan referencia + cliente + estado.
                    ->visibleFrom('lg'),
                TextColumn::make('customer_name')
                    ->label(__('Customer name'))
                    ->searchable()
                    ->limit(40),
                TextColumn::make('address_text')
                    ->label(__('Delivery address'))
                    ->limit(50)
                    ->wrap()
                    // Mobile: la dirección es larga; se oculta en el teléfono.
                    ->visibleFrom('md'),
                TextColumn::make('address_confidence')
                    ->label(__('Confidence'))
                    ->badge()
                    // Score de la dirección como badge "score · level", con color según el nivel de dominio.
                    ->formatStateUsing(static fn (int | string $state, ShipmentRecord $record): string => "{$state} · ".(self::confidenceLevels()[$record->address_confidence_level] ?? $record->address_confidence_level))
                    ->color(static fn (ShipmentRecord $record): string => match ($record->address_confidence_level) {
                        'HIGH' => 'success',
                        'MEDIUM' => 'warning',
                        default => 'danger',
                    })
                    ->sortable()
                    // Mobile: muy secundaria (score de geocodificación); solo en pantallas anchas.
                    ->visibleFrom('lg'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => self::statuses()[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('service_level')
                    ->label(__('Service level'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => self::serviceLevels()[$state] ?? $state)
                    ->color(static fn (string $state): string => match ($state) {
                        'same_day' => 'danger',
                        'express' => 'warning',
                        default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('cod_amount_cents')
                    ->label(__('Cash on delivery'))
                    ->badge()
                    ->color('success')
                    ->state(static fn (ShipmentRecord $record): ?string => self::codLabel($record))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('delivery_date')
                    ->label(__('Delivery slot'))
                    ->placeholder(__('Not scheduled'))
                    ->formatStateUsing(static function (string $state, $record): string {
                        $window = $record->delivery_window_start !== null && $record->delivery_window_end !== null
                            ? " {$record->delivery_window_start}–{$record->delivery_window_end}"
                            : '';

                        return $state.$window;
                    })
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label(__('Source'))
                    ->options(self::sources())
                    ->native(false),
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(self::statuses())
                    ->native(false),
                SelectFilter::make('service_level')
                    ->label(__('Service level'))
                    ->options(self::serviceLevels())
                    ->native(false),
            ])
            ->recordUrl(static fn (ShipmentRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                self::reGeocodeAction(),
                self::rescheduleAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    TableCsvExport::bulkAction(),
                ]),
            ])
            // Orden por defecto por la PK (UUID v7): es cronológico igual que external_id pero se sirve del
            // índice primario, así el listado principal no cae en un filesort sobre external_id a escala.
            ->defaultSort('id')
            ->emptyStateHeading(__('No orders yet'))
            ->emptyStateDescription(__('Orders to deliver appear here as they come in from stores and other sources. Each one can then be planned and shipped.'))
            ->emptyStateIcon('heroicon-o-truck');
    }

    /**
     * Un pedido ENTREGADO queda bloqueado: no se edita (Filament oculta «Editar» y niega la página de
     * edición). La misma regla vive en el dominio y en la fila; acá solo se quita la opción de la vista.
     * Editar es de administrador y supervisor: el planificador solo consulta.
     */
    public static function canEdit(Model $record): bool
    {
        return self::canWriteAsOffice()
            && parent::canEdit($record)
            && strtoupper((string) $record->getAttribute('status')) !== ShipmentStatus::Delivered->value;
    }

    /**
     * Acción de re-geocodificación: recalcula la confianza de la dirección despachando el comando
     * por el CommandBus (nunca tocando Infrastructure ni el dominio directamente).
     */
    private static function reGeocodeAction(): Action
    {
        return Action::make('reGeocode')
            ->label(__('Re-geocode'))
            ->icon('heroicon-o-map-pin')
            ->requiresConfirmation()
            ->modalHeading(__('Re-geocode address'))
            ->modalDescription(__('Recalculate the address confidence for this order.'))
            // Un pedido entregado ya no cambia su dirección. Escritura de oficina: el planificador no la ve.
            ->visible(static fn (ShipmentRecord $record): bool => self::canWriteAsOffice()
                && (string) $record->status !== ShipmentStatus::Delivered->value)
            ->action(function (ShipmentRecord $record): void {
                /** @var CommandBus $commandBus */
                $commandBus = app(CommandBus::class);
                $commandBus->dispatch(new GeocodeShipmentAddress((string) $record->getKey()));

                Notification::make()
                    ->title(__('Address re-geocoded'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Acción de REPROGRAMACIÓN de la entrega: cambia la fecha/ventana del envío (tras el pago, antes de
     * entregar). Despacha RescheduleShipmentDelivery por el CommandBus; el seguimiento del cliente pasa a
     * «reprogramada» y se dispara el aviso. Oculta en envíos cerrados (entregados/fallidos/cancelados).
     *
     * Es la única escritura que también hace el planificador, y solo sobre pedidos de su alcance por ciudad:
     * fuera de alcance la acción avisa y no cambia nada (misma regla que POST /app/shipments/reschedule).
     */
    private static function rescheduleAction(): Action
    {
        return Action::make('reschedule')
            ->label(__('Reschedule delivery'))
            ->icon('heroicon-o-calendar-days')
            ->modalHeading(__('Reschedule delivery'))
            ->modalSubmitActionLabel(__('Reschedule'))
            ->visible(static fn (ShipmentRecord $record): bool => !in_array(
                (string) $record->status,
                [ShipmentStatus::Delivered->value, ShipmentStatus::Failed->value, ShipmentStatus::Cancelled->value],
                true,
            ))
            ->schema([
                DatePicker::make('delivery_date')
                    ->label(__('New delivery date'))
                    ->native(false)
                    ->required(),
                TimePicker::make('window_start')
                    ->label(__('Window start'))
                    ->seconds(false)
                    ->required(),
                TimePicker::make('window_end')
                    ->label(__('Window end'))
                    ->seconds(false)
                    ->required(),
                Textarea::make('reason')
                    ->label(__('Reason'))
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->action(function (array $data, ShipmentRecord $record): void {
                /** @var QueryBus $queryBus */
                $queryBus = app(QueryBus::class);
                /** @var ShipmentScopeDecision $scope */
                $scope = $queryBus->ask(new CheckShipmentScope(
                    ScopeActorResolver::fromUser(auth()->user()),
                    shipmentIds: [(string) $record->getKey()],
                ));
                if (!$scope->allowed) {
                    Notification::make()
                        ->title(__('This order is outside your city'))
                        ->body(__('You can view it, but only orders of your city can be rescheduled.'))
                        ->danger()
                        ->send();

                    return;
                }

                /** @var CommandBus $commandBus */
                $commandBus = app(CommandBus::class);
                $commandBus->dispatch(new RescheduleShipmentDelivery(
                    shipmentId: (string) $record->getKey(),
                    deliveryDate: (string) $data['delivery_date'],
                    windowStart: substr((string) $data['window_start'], 0, 5),
                    windowEnd: substr((string) $data['window_end'], 0, 5),
                    reason: is_string($data['reason'] ?? null) && $data['reason'] !== '' ? $data['reason'] : null,
                ));

                Notification::make()
                    ->title(__('Delivery rescheduled'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Managers de relaciones: líneas de producto y unidades físicas del pedido, embebidos en la vista/edición.
     *
     * @return array<int, class-string>
     */
    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
            UnitsRelationManager::class,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListShipments::route('/'),
            'view' => ViewShipment::route('/{record}'),
            'edit' => EditShipment::route('/{record}/edit'),
        ];
    }
}
