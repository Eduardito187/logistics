<?php

declare(strict_types=1);

namespace Commerce\Accounts\Presentation\Filament\Resources;

use Commerce\Accounts\Application\Command\ActivateAccount\ActivateAccount;
use Commerce\Accounts\Application\Command\SetBusinessTerms\SetBusinessTerms;
use Commerce\Accounts\Application\Command\SuspendAccount\SuspendAccount;
use Commerce\Accounts\Infrastructure\Persistence\Eloquent\Model\AccountRecord;
use Commerce\Accounts\Presentation\Filament\Resources\BusinessAccountResource\Pages\ListBusinessAccounts;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de las CUENTAS DE CLIENTE B2B (empresa/mayorista/corporativo) del frente comercial (OLA 4.1).
 *
 * Una cuenta B2B es una `Account` de tipo Company (por eso la query se acota a `type = company`): mayorista
 * y corporativo son el mismo cliente B2B, solo cambia el segmento y las condiciones. El alta nace del
 * storefront/API (requiere un usuario de `access`), así que aquí NO hay creación manual: la oficina gestiona
 * sus CONDICIONES comerciales —segmento, término de pago y modalidad de transporte por defecto— y su estado,
 * siempre vía el bus CQRS (los Resources de Filament nunca escriben el record a mano).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). El id (UUID) nunca se muestra: la
 * cuenta se identifica por su razón social (`display_name`).
 */
final class BusinessAccountResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = AccountRecord::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-building-office-2';

    /**
     * Opciones legibles del segmento B2B (valor del enum → etiqueta en inglés).
     *
     * @var array<string, string>
     */
    private const SEGMENTS = [
        'wholesale' => 'Wholesale',
        'corporate' => 'Corporate',
    ];

    /**
     * Opciones legibles del término de pago.
     *
     * @var array<string, string>
     */
    private const PAYMENT_TERMS = [
        'prepaid' => 'Prepaid',
        'net_15' => 'Net 15 days',
        'net_30' => 'Net 30 days',
        'net_60' => 'Net 60 days',
    ];

    /**
     * Opciones legibles de la modalidad de transporte por defecto.
     *
     * @var array<string, string>
     */
    private const TRANSPORT_MODES = [
        'own_fleet' => 'Own fleet',
        'third_party' => 'Third party carrier',
        'customer_pickup_own_vehicle' => 'Customer pickup (own vehicle)',
    ];

    public static function getNavigationGroup(): string
    {
        return __('Orders & customers');
    }

    // Fuera del menú global: su hogar es el hub «Catalog & sales» (CatalogSalesHub), que lo ofrece como tarjeta.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationSort(): int
    {
        return 20;
    }

    public static function getModelLabel(): string
    {
        return __('Business account');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Business accounts');
    }

    /**
     * Solo las cuentas B2B (empresas): una cuenta B2C (persona) no es un cliente B2B.
     *
     * @return Builder<AccountRecord>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<AccountRecord> $query */
        $query = parent::getEloquentQuery();

        return $query->where('type', 'company');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // El id (UUID) nunca se muestra: la cuenta se identifica por su razón social.
                TextColumn::make('display_name')
                    ->label(__('Company'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tax_id')
                    ->label(__('Tax ID'))
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('business_segment')
                    ->label(__('Segment'))
                    ->badge()
                    ->placeholder('—')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? (string) __(self::SEGMENTS[$state] ?? $state) : '—'),
                TextColumn::make('payment_term')
                    ->label(__('Payment term'))
                    ->placeholder('—')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? (string) __(self::PAYMENT_TERMS[$state] ?? $state) : '—'),
                TextColumn::make('default_transport_mode')
                    ->label(__('Default transport'))
                    ->placeholder('—')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? (string) __(self::TRANSPORT_MODES[$state] ?? $state) : '—'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(static fn (string $state): string => $state === 'active' ? 'success' : 'danger')
                    ->formatStateUsing(static fn (string $state): string => (string) __(ucfirst($state)))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('business_segment')
                    ->label(__('Segment'))
                    ->native(false)
                    ->options(array_map(static fn (string $label): string => (string) __($label), self::SEGMENTS)),
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->native(false)
                    ->options([
                        'active' => __('Active'),
                        'suspended' => __('Suspended'),
                    ]),
            ])
            ->recordActions([
                self::setTermsAction(),
                self::suspendAction(),
                self::activateAction(),
            ])
            ->emptyStateHeading(__('No business accounts yet'))
            ->emptyStateDescription(__('Company customers appear here after they sign up through the store or the API. The first one shows up as soon as a company registers.'))
            ->emptyStateIcon('heroicon-o-building-office-2')
            ->defaultSort('display_name');
    }

    /**
     * Fija/actualiza las condiciones comerciales B2B de la cuenta: despacha SetBusinessTerms al bus CQRS
     * (no escribe el record). El formulario prellena los valores vigentes.
     */
    public static function setTermsAction(): Action
    {
        return Action::make('setTerms')
            ->label(__('Set commercial terms'))
            ->icon('heroicon-o-adjustments-horizontal')
            ->modalHeading(__('Set commercial terms'))
            ->fillForm(static fn (AccountRecord $record): array => [
                'segment' => $record->business_segment,
                'payment_term' => $record->payment_term,
                'default_transport_mode' => $record->default_transport_mode,
            ])
            ->schema([
                Select::make('segment')
                    ->label(__('Segment'))
                    ->native(false)
                    ->required()
                    ->options(array_map(static fn (string $label): string => (string) __($label), self::SEGMENTS)),
                Select::make('payment_term')
                    ->label(__('Payment term'))
                    ->native(false)
                    ->required()
                    ->options(array_map(static fn (string $label): string => (string) __($label), self::PAYMENT_TERMS)),
                Select::make('default_transport_mode')
                    ->label(__('Default transport mode'))
                    ->native(false)
                    ->required()
                    ->options(array_map(static fn (string $label): string => (string) __($label), self::TRANSPORT_MODES)),
            ])
            ->action(static function (AccountRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new SetBusinessTerms(
                    accountId: (string) $record->getKey(),
                    segment: (string) $data['segment'],
                    paymentTerm: (string) $data['payment_term'],
                    defaultTransportMode: (string) $data['default_transport_mode'],
                ));

                Notification::make()
                    ->title(__('Commercial terms updated'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Suspende la cuenta (SuspendAccount por el bus CQRS). Oculta si ya está suspendida.
     */
    public static function suspendAction(): Action
    {
        return Action::make('suspend')
            ->label(__('Suspend'))
            ->icon('heroicon-o-pause-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(static fn (AccountRecord $record): bool => $record->status !== 'suspended')
            ->action(static function (AccountRecord $record): void {
                app(CommandBus::class)->dispatch(new SuspendAccount(accountId: (string) $record->getKey()));

                Notification::make()
                    ->title(__('Account suspended'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Reactiva la cuenta (ActivateAccount por el bus CQRS). Oculta si ya está activa.
     */
    public static function activateAction(): Action
    {
        return Action::make('activate')
            ->label(__('Activate'))
            ->icon('heroicon-o-play-circle')
            ->color('success')
            ->requiresConfirmation()
            ->visible(static fn (AccountRecord $record): bool => $record->status !== 'active')
            ->action(static function (AccountRecord $record): void {
                app(CommandBus::class)->dispatch(new ActivateAccount(accountId: (string) $record->getKey()));

                Notification::make()
                    ->title(__('Account activated'))
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListBusinessAccounts::route('/'),
        ];
    }
}
