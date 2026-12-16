<?php

declare(strict_types=1);

namespace Logistics\SapConnector\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Logistics\Access\Presentation\Filament\Concerns\AdminOnly;
use Logistics\SapConnector\Application\Command\AcknowledgeStockTransfer\AcknowledgeStockTransfer;
use Logistics\SapConnector\Domain\Exception\SapConnectorException;
use Logistics\SapConnector\Domain\ValueObject\TransferKind;
use Logistics\SapConnector\Domain\ValueObject\TransferStatus;
use Logistics\SapConnector\Infrastructure\Persistence\Eloquent\StockTransferRecord;
use Logistics\SapConnector\Presentation\Filament\Resources\StockTransferResource\Pages;
use Logistics\Sellers\Infrastructure\Persistence\Eloquent\Model\SellerRecord;
use Logistics\Shared\Application\Command\CommandBus;
use UnitEnum;

/**
 * Panel de reconciliación de traspasos de stock a SAP (P2-SAP-04): lista los traspasos y su estado, con
 * foco en los pendientes y fallidos, y permite disparar una corrida de despacho desde el encabezado.
 *
 * Es de solo lectura: los traspasos se crean por recepción en nodo (evento → outbox → SAP), nunca a
 * mano. Excepción consciente de capas: Filament se apoya en el Record de Infrastructure; la corrida de
 * despacho se dispara por el CommandBus (Application), no tocando SAP dentro del request.
 *
 * Todo texto visible va en inglés (convención del admin de la plataforma).
 */
final class StockTransferResource extends Resource
{
    use AdminOnly;

    /**
     * Vida del caché del mapa de sellers (segundos).
     *
     * Antes se memoizaba en una propiedad estática ("por request"), pero bajo Octane el worker vive
     * entre requests y esa estática serviría nombres viejos indefinidamente además de crecer en memoria;
     * el caché con TTL se refresca solo (staleness ≤60s, aceptable para razones sociales).
     */
    private const SELLER_NAMES_TTL = 60;

    protected static ?string $model = StockTransferRecord::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static string | UnitEnum | null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'SAP stock transfers';

    protected static ?string $modelLabel = 'stock transfer';

    protected static ?string $pluralModelLabel = 'stock transfers';

    // Fuera del menú global: el hogar de este recurso es el hub «Integrations & system» (IntegrationsHub),
    // que agrupa el plumbing SAP y la mecánica interna (outbox, versiones de config) en tarjetas llanas.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }

    public static function getNavigationSort(): int
    {
        return 22;
    }

    public static function getNavigationLabel(): string
    {
        return __('SAP stock transfers');
    }

    public static function getModelLabel(): string
    {
        return __('stock transfer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('stock transfers');
    }

    protected static ?string $recordTitleAttribute = 'shipment_ref';

    /**
     * Los traspasos no se dan de alta desde el admin: nacen de la recepción en nodo.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Vista de detalle de un traspaso (solo lectura): útil en reconciliación para inspeccionar la
     * coordenada SAP, el estado y el último error sin salir del panel.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('shipment_ref')
                ->label(__('Shipment'))
                ->copyable(),
            // event_id (UUID de la recepción) es técnico sin valor legible: no se muestra. La referencia
            // de negocio del traspaso es shipment_ref (y el SKU/material de abajo).
            TextEntry::make('mapping.sku')
                ->label(__('Platform SKU'))
                ->placeholder(__('Unmapped')),
            TextEntry::make('material')
                ->label(__('SAP material')),
            TextEntry::make('center')
                ->label(__('Center')),
            TextEntry::make('warehouse')
                ->label(__('Warehouse')),
            TextEntry::make('quantity')
                ->label(__('Quantity'))
                ->numeric(),
            TextEntry::make('transfer_kind')
                ->label(__('Ownership'))
                ->badge()
                ->formatStateUsing(static fn (string $state): string => self::ownershipLabel($state))
                ->color(static fn (string $state): string => $state === TransferKind::Consignment->value ? 'warning' : 'gray'),
            // Para consignación, el dueño es el seller; para stock propio, Dismac. Nunca se muestra el UUID.
            TextEntry::make('owner_party_id')
                ->label(__('Owner'))
                ->state(static fn (StockTransferRecord $record): string => self::ownerName($record->owner_party_id)),
            TextEntry::make('status')
                ->label(__('Status'))
                ->badge()
                ->formatStateUsing(static fn (string $state): string => __(ucfirst(strtolower($state))))
                ->color(static fn (string $state): string => match ($state) {
                    TransferStatus::Acknowledged->value => 'success',
                    TransferStatus::Sent->value => 'info',
                    TransferStatus::Failed->value => 'danger',
                    default => 'warning',
                }),
            TextEntry::make('last_error')
                ->label(__('Last error'))
                ->placeholder('—')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('shipment_ref')
                    ->label(__('Shipment'))
                    ->searchable()
                    ->sortable(),
                // event_id (UUID de la recepción) es técnico sin valor legible: no se muestra en la tabla.
                TextColumn::make('mapping.sku')
                    ->label(__('Platform SKU'))
                    ->placeholder(__('Unmapped'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('material')
                    ->label(__('SAP material'))
                    ->searchable(),
                TextColumn::make('center')
                    ->label(__('Center')),
                TextColumn::make('warehouse')
                    ->label(__('Warehouse')),
                TextColumn::make('quantity')
                    ->label(__('Quantity'))
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('transfer_kind')
                    ->label(__('Ownership'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => self::ownershipLabel($state))
                    ->color(static fn (string $state): string => $state === TransferKind::Consignment->value ? 'warning' : 'gray'),
                // Dueño legible (seller o Dismac), resuelto en lote; el UUID del seller nunca se muestra.
                TextColumn::make('owner_party_id')
                    ->label(__('Owner'))
                    ->state(static fn (StockTransferRecord $record): string => self::ownerName($record->owner_party_id))
                    ->toggleable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => __(ucfirst(strtolower($state))))
                    ->color(static fn (string $state): string => match ($state) {
                        TransferStatus::Acknowledged->value => 'success',
                        TransferStatus::Sent->value => 'info',
                        TransferStatus::Failed->value => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('last_error')
                    ->label(__('Last error'))
                    ->wrap()
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->defaultSort('status')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->native(false)
                    ->options([
                        TransferStatus::Pending->value => __('Pending'),
                        TransferStatus::Sent->value => __('Sent'),
                        TransferStatus::Acknowledged->value => __('Acknowledged'),
                        TransferStatus::Failed->value => __('Failed'),
                    ]),
                SelectFilter::make('transfer_kind')
                    ->label(__('Ownership'))
                    ->native(false)
                    ->options([
                        TransferKind::Owned->value => __('Owned (retail)'),
                        TransferKind::Consignment->value => __('Consignment'),
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                self::acknowledgeAction(),
            ])
            ->emptyStateHeading(__('No stock movements yet'))
            ->emptyStateDescription(__('This tracks stock moved between warehouses and reported to the company accounting system. Entries show up here on their own when goods are received at a location.'))
            ->emptyStateIcon('heroicon-o-arrow-path-rounded-square');
    }

    /**
     * Flujo de reconciliación: registrar la confirmación de SAP sobre un traspaso ya enviado (caso de
     * uso AcknowledgeStockTransfer). Cierra el ciclo (Sent → Acknowledged) y lo saca de los pendientes.
     *
     * Solo visible cuando el traspaso está en Sent (única transición válida). Se delega en el CommandBus,
     * que resuelve el traspaso por su reception event ID; nunca se escribe el Record a mano.
     */
    private static function acknowledgeAction(): Action
    {
        return Action::make('acknowledge')
            ->label(__('Acknowledge'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Acknowledge SAP stock transfer'))
            ->modalDescription(__('Record SAP confirmation for this transfer. Only sent transfers can be acknowledged.'))
            ->modalSubmitActionLabel(__('Acknowledge'))
            ->visible(static fn (StockTransferRecord $record): bool => $record->status === TransferStatus::Sent->value)
            ->action(function (StockTransferRecord $record, CommandBus $commandBus): void {
                try {
                    $commandBus->dispatch(new AcknowledgeStockTransfer($record->event_id));
                } catch (SapConnectorException $exception) {
                    Notification::make()
                        ->title(__('Could not acknowledge transfer'))
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('Stock transfer acknowledged'))
                    ->body(__('SAP confirmation was recorded; the transfer is now acknowledged.'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Etiqueta legible de la propiedad del traspaso (stock propio vs. consignación de seller).
     */
    private static function ownershipLabel(string $kind): string
    {
        return $kind === TransferKind::Consignment->value ? __('Consignment') : __('Owned (retail)');
    }

    /**
     * Dueño legible del stock: el seller en una consignación, o Dismac para el stock propio. Resuelve el
     * nombre del seller por lectura cross-context en lote (read-only), sin acoplar contextos ni mostrar UUID.
     */
    private static function ownerName(?string $sellerId): string
    {
        if ($sellerId === null) {
            return __('Dismac');
        }

        return self::sellerNames()[$sellerId] ?? __('Seller');
    }

    /**
     * Mapa id => razón social de los sellers, resuelto en lote y cacheado con TTL corto. Comparte la
     * clave 'admin:seller-names' con los demás resources que resuelven la misma tabla (reutiliza caché).
     * Degrada a mapa vacío si la tabla no existe (el dueño cae al placeholder, nunca rompe el render).
     *
     * @return array<string, string>
     */
    private static function sellerNames(): array
    {
        return Cache::remember(
            'admin:seller-names',
            self::SELLER_NAMES_TTL,
            static function (): array {
                try {
                    /** @var array<string, string> $names */
                    $names = SellerRecord::query()->pluck('legal_name', 'id')->all();

                    return $names;
                } catch (\Throwable) {
                    return [];
                }
            },
        );
    }

    /**
     * Eager-load del mapeo de material para que la columna legible "Platform SKU" no dispare N+1 al
     * resolver el SKU de cada traspaso en el panel de reconciliación.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('mapping');
    }

    /**
     * @return array<string, class-string<Page>|PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockTransfers::route('/'),
            'view' => Pages\ViewStockTransfer::route('/{record}'),
        ];
    }
}
