<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Filament\Resources;

use App\Filament\Support\RequestScopedQuery;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Logistics\Shared\Presentation\Filament\Concerns\PlanningOffice;
use Logistics\Shared\Presentation\Filament\Concerns\ScopesToUserCity;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\PhysicalUnitRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentLineRecord;
use Logistics\Shipments\Presentation\Filament\Resources\PhysicalUnitResource\Pages\CreatePhysicalUnit;
use Logistics\Shipments\Presentation\Filament\Resources\PhysicalUnitResource\Pages\EditPhysicalUnit;
use Logistics\Shipments\Presentation\Filament\Resources\PhysicalUnitResource\Pages\ListPhysicalUnits;
use Logistics\Shipments\Presentation\Filament\Resources\PhysicalUnitResource\Pages\ViewPhysicalUnit;

/**
 * Admin de unidades físicas: una unidad física por unidad de producto, con su "N de M" de unidad y
 * de pieza. Es la unidad que se escanea en preparación, carga y entrega.
 *
 * Filament opera sobre el record Eloquent (PhysicalUnitRecord). Los selects de pedido y línea son
 * buscables y usan las relaciones reales. Cada texto visible va en inglés (regla 5 del proyecto).
 *
 * @extends resource<PhysicalUnitRecord>
 */
final class PhysicalUnitResource extends Resource
{
    use PlainNavigationLabel;
    use PlanningOffice;
    use ScopesToUserCity;

    protected static ?string $model = PhysicalUnitRecord::class;

    protected static ?int $navigationSort = 20;

    // Fuera del menú: el paquete DEPENDE del envío; su hogar es la ficha 360 del envío (sección «Gestión
    // del envío»), que enlaza a su lista ya filtrada por el envío. No es un ítem suelto del menú.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /**
     * Título humano de la unidad física: referencia del pedido + posición "unidad/total" (nunca el UUID crudo).
     */
    public static function getRecordTitle(?Model $record): ?string
    {
        if (!$record instanceof PhysicalUnitRecord) {
            return null;
        }

        $reference = $record->shipment->external_id ?? __('Order');

        return "{$reference} — ".__('unit')." {$record->unit_index}/{$record->unit_total}";
    }

    /**
     * Carga anticipada del pedido y la línea: la tabla muestra referencia y SKU humanos sin N+1.
     *
     * Alcance por ciudad: un usuario acotado solo ve los productos de los pedidos de su ciudad.
     *
     * @return Builder<PhysicalUnitRecord>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['shipment', 'line']);
        self::scopeToUserCityByShipment($query, 'shipment_units.shipment_id');

        return $query;
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-cube';
    }

    public static function getNavigationGroup(): string
    {
        return __('Orders & customers');
    }

    public static function getModelLabel(): string
    {
        return __('Package');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Packages');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('shipment_id')
                ->label(__('Order'))
                ->relationship('shipment', 'external_id')
                ->searchable()
                ->preload()
                ->native(false)
                ->required(),
            Select::make('line_id')
                ->label(__('Order line'))
                ->relationship('line', 'sku')
                ->getOptionLabelFromRecordUsing(static fn (ShipmentLineRecord $record): string => "{$record->sku} — {$record->product_name}")
                ->searchable()
                ->preload()
                ->native(false)
                ->required(),
            TextInput::make('unit_index')
                ->label(__('Unit index'))
                ->required()
                ->numeric()
                ->minValue(1),
            TextInput::make('unit_total')
                ->label(__('Units total'))
                ->required()
                ->numeric()
                ->minValue(1),
            TextInput::make('piece_index')
                ->label(__('Piece index'))
                ->required()
                ->numeric()
                ->minValue(1),
            TextInput::make('piece_total')
                ->label(__('Pieces total'))
                ->required()
                ->numeric()
                ->minValue(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Acota a la entidad padre al abrir desde su ficha 360 (?shipment=<id>).
            ->modifyQueryUsing(RequestScopedQuery::by('shipment', 'shipment_id'))
            // Tabla de alto volumen (una fila por unidad de producto): no consultar al pintar; se carga al
            // interactuar/filtrar (desde la ficha del envío llega ya filtrada por envío).
            ->deferLoading()
            ->columns([
                TextColumn::make('shipment.external_id')
                    ->label(__('Order'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('line.sku')
                    ->label(__('SKU'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('line.product_name')
                    ->label(__('Product'))
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('unit_index')
                    ->label(__('Unit'))
                    ->formatStateUsing(static fn (int $state, PhysicalUnitRecord $record): string => "{$state}/{$record->unit_total}"),
                TextColumn::make('piece_index')
                    ->label(__('Piece'))
                    ->formatStateUsing(static fn (int $state, PhysicalUnitRecord $record): string => "{$state}/{$record->piece_total}"),
                // El UUID de la unidad física (pk) no se muestra: la fila ya se identifica por pedido + SKU + "N/M".
            ])
            ->filters([
                SelectFilter::make('shipment_id')
                    ->label(__('Order'))
                    // Las opciones del filtro respetan el alcance por ciudad del usuario.
                    ->relationship('shipment', 'external_id', static function (Builder $query): void {
                        self::scopeShipmentsToUserCity($query);
                    })
                    ->searchable()
                    ->preload()
                    ->native(false),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No items yet'))
            ->emptyStateDescription(__('Each row is one physical item of an order, shown by product name and SKU. They appear once an order is split into items to ship.'))
            ->emptyStateIcon('heroicon-o-cube');
    }

    /**
     * El planificador solo CONSULTA este recurso: crear, editar y borrar son de administrador y supervisor.
     */
    public static function canCreate(): bool
    {
        return self::canWriteAsOffice() && parent::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canWriteAsOffice() && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return self::canWriteAsOffice() && parent::canDelete($record);
    }

    public static function canDeleteAny(): bool
    {
        return self::canWriteAsOffice() && parent::canDeleteAny();
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListPhysicalUnits::route('/'),
            'create' => CreatePhysicalUnit::route('/create'),
            'view' => ViewPhysicalUnit::route('/{record}'),
            'edit' => EditPhysicalUnit::route('/{record}/edit'),
        ];
    }
}
