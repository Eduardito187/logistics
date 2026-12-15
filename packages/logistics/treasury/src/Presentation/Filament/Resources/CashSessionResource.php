<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Filament\Resources;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Logistics\Treasury\Application\Command\ReconcileCashSession\ReconcileCashSession;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource\Pages\ListCashSessions;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource\Pages\ViewCashSession;

/**
 * Cockpit de caja (COD): sesiones de caja por actor y jornada, con lo esperado (cobrado) frente a lo
 * declarado y la diferencia. Filament se apoya en CashSessionRecord como proyección de lectura; la única
 * mutación (conciliar) se hace por el CommandBus CQRS. La caja la ABRE y acumula el adaptador de outbox,
 * no el admin: por eso no hay alta manual.
 *
 * Sin UUID visible: la caja se identifica por el actor (nombre legible del usuario) y la fecha.
 */
final class CashSessionResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = CashSessionRecord::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-banknotes';

    // Tucado: se alcanza desde el hub de sección DispatchHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationSort(): int
    {
        return 44;
    }

    public static function getModelLabel(): string
    {
        return __('Cash session');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Cash sessions');
    }

    /**
     * Vista de detalle (solo lectura): cabecera + cobros de la jornada.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Cash session'))
                ->schema([
                    TextEntry::make('actor_id')
                        ->label(__('Collected by'))
                        ->formatStateUsing(static fn (string $state): string => self::actorLabel($state)),
                    TextEntry::make('session_date')->label(__('Session date'))->date(),
                    TextEntry::make('currency')->label(__('Currency')),
                    TextEntry::make('collected_cents')
                        ->label(__('Collected (expected)'))
                        ->formatStateUsing(static fn (mixed $state): string => self::money($state)),
                    TextEntry::make('declared_cents')
                        ->label(__('Declared'))
                        ->formatStateUsing(static fn (mixed $state): string => $state === null ? __('Pending') : self::money($state)),
                    TextEntry::make('variance_cents')
                        ->label(__('Variance'))
                        ->badge()
                        ->color(static fn (mixed $state): string => self::varianceColor($state))
                        ->formatStateUsing(static fn (mixed $state): string => $state === null ? __('Pending') : self::money($state)),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->color(static fn (string $state): string => self::statusColor($state))
                        ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
                    TextEntry::make('reconciled_by')->label(__('Reconciled by')),
                ])
                ->columns(3),
            Section::make(__('Collections'))
                ->schema([
                    RepeatableEntry::make('entries')
                        ->label('')
                        ->schema([
                            TextEntry::make('method')
                                ->label(__('Method'))
                                ->formatStateUsing(static fn (string $state): string => self::methodLabel($state)),
                            TextEntry::make('amount_cents')
                                ->label(__('Amount'))
                                ->formatStateUsing(static fn (mixed $state): string => self::money($state)),
                            TextEntry::make('occurred_at')->label(__('Collected at')),
                        ])
                        ->columns(3),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(static fn (CashSessionRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->defaultSort('session_date', 'desc')
            ->columns([
                TextColumn::make('actor_id')
                    ->label(__('Collected by'))
                    ->formatStateUsing(static fn (string $state): string => self::actorLabel($state))
                    ->searchable(),
                TextColumn::make('session_date')
                    ->label(__('Session date'))
                    ->date()
                    ->sortable(),
                TextColumn::make('collected_cents')
                    ->label(__('Collected (expected)'))
                    ->formatStateUsing(static fn (mixed $state): string => self::money($state)),
                TextColumn::make('declared_cents')
                    ->label(__('Declared'))
                    ->formatStateUsing(static fn (mixed $state): string => $state === null ? __('Pending') : self::money($state)),
                TextColumn::make('variance_cents')
                    ->label(__('Variance'))
                    ->badge()
                    ->color(static fn (mixed $state): string => self::varianceColor($state))
                    ->formatStateUsing(static fn (mixed $state): string => $state === null ? __('Pending') : self::money($state)),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(static fn (string $state): string => self::statusColor($state))
                    ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options([
                        'open' => __('Open'),
                        'reconciled' => __('Reconciled'),
                    ])
                    ->native(false),
            ])
            ->emptyStateHeading(__('No cash sessions yet'))
            ->emptyStateDescription(__('Cash sessions track money collected on delivery for each person and day. A session appears when cash-on-delivery is collected.'))
            ->emptyStateIcon('heroicon-o-banknotes')
            ->recordActions([
                self::reconcileAction(),
            ]);
    }

    private static function reconcileAction(): Action
    {
        return Action::make('reconcile')
            ->label(__('Reconcile'))
            ->icon('heroicon-o-calculator')
            ->color('success')
            ->visible(static fn (CashSessionRecord $record): bool => $record->status === 'open')
            ->modalHeading(__('Reconcile cash session'))
            ->modalDescription(__('Declare the counted cash. The variance is the declared amount minus the collected total.'))
            ->schema([
                TextInput::make('declared_cents')
                    ->label(__('Declared cash (cents)'))
                    ->numeric()
                    ->minValue(0)
                    ->required(),
                TextInput::make('reconciled_by')
                    ->label(__('Reconciled by'))
                    ->required()
                    ->maxLength(128),
            ])
            ->action(static function (CashSessionRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new ReconcileCashSession(
                    declaredCents: (int) ($data['declared_cents'] ?? 0),
                    reconciledBy: (string) ($data['reconciled_by'] ?? ''),
                    cashSessionId: (string) $record->getKey(),
                ));
                Notification::make()->title(__('Cash session reconciled'))->success()->send();
            });
    }

    /**
     * Etiqueta legible del actor que cobró: nombre del usuario por su id; si no resuelve, cae al propio id.
     */
    private static function actorLabel(string $actorId): string
    {
        $actorId = trim($actorId);
        if ($actorId === '' || !DbSchema::hasTable('users')) {
            return $actorId;
        }
        $user = DB::table('users')->where('id', $actorId)->first(['name']);
        if ($user === null || !isset($user->name)) {
            return $actorId;
        }

        return (string) $user->name;
    }

    private static function money(mixed $cents): string
    {
        return number_format(((int) $cents) / 100, 2);
    }

    private static function varianceColor(mixed $state): string
    {
        if ($state === null) {
            return 'gray';
        }

        return ((int) $state) === 0 ? 'success' : 'danger';
    }

    /**
     * @return array<string, string>
     */
    private static function methodOptions(): array
    {
        return [
            'cash' => __('Cash'),
            'qr' => __('QR'),
            'transfer' => __('Transfer'),
            'card' => __('Card'),
        ];
    }

    private static function methodLabel(string $state): string
    {
        return self::methodOptions()[$state] ?? $state;
    }

    private static function statusColor(string $state): string
    {
        return match ($state) {
            'reconciled' => 'success',
            'open' => 'info',
            default => 'gray',
        };
    }

    private static function statusLabel(string $state): string
    {
        return match ($state) {
            'open' => __('Open'),
            'reconciled' => __('Reconciled'),
            default => $state,
        };
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListCashSessions::route('/'),
            'view' => ViewCashSession::route('/{record}'),
        ];
    }
}
