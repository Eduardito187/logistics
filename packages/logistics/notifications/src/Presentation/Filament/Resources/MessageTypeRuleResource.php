<?php

declare(strict_types=1);

namespace Logistics\Notifications\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Logistics\Access\Presentation\Filament\Concerns\AdminOnly;
use Logistics\Notifications\Application\Command\ResetMessageTypeRule\ResetMessageTypeRule;
use Logistics\Notifications\Domain\ValueObject\EscalateCondition;
use Logistics\Notifications\Infrastructure\Persistence\Eloquent\MessageTypeRuleRecord;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTypeRuleResource\Pages\CreateMessageTypeRule;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTypeRuleResource\Pages\EditMessageTypeRule;
use Logistics\Notifications\Presentation\Filament\Resources\MessageTypeRuleResource\Pages\ListMessageTypeRules;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Admin de las reglas de cascada configurables por tipo de mensaje (P1-NOT-01). Define qué canales se
 * intentan, en qué orden, y bajo qué condición se escala al siguiente. Un tipo sin regla usa la
 * cascada por defecto del ADR 006 (ver la página "Message Type Rules").
 *
 * Todo texto visible va en inglés y los selects usan ->native(false) (regla CLAUDE.md #5). El select de
 * canales es múltiple y reordenable: su orden ES el orden de la cascada.
 */
final class MessageTypeRuleResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = MessageTypeRuleRecord::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $recordTitleAttribute = 'message_type';

    // Fuera del menú global: el hogar de este recurso es el hub «Notifications & devices»
    // (NotificationsSettingsHub), que agrupa mensajería y catálogos de apoyo en tarjetas llanas.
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
        return 34;
    }

    public static function getNavigationLabel(): string
    {
        return __('Cascade Rules');
    }

    public static function getModelLabel(): string
    {
        return __('cascade rule');
    }

    public static function getPluralModelLabel(): string
    {
        return __('cascade rules');
    }

    /**
     * Etiquetas humanas (traducibles) para cada tipo de mensaje (nunca el valor crudo del enum).
     *
     * @return array<string, string>
     */
    private static function messageTypes(): array
    {
        return [
            'PURCHASE_CONFIRMED' => __('Purchase confirmed'),
            'ORDER_RECEIVED' => __('Order received'),
            'AT_DISTRIBUTION_CENTER' => __('At distribution center'),
            'IN_PREPARATION' => __('In preparation'),
            'LOADED' => __('Loaded'),
            'EN_ROUTE' => __('En route'),
            'ARRIVING' => __('Arriving'),
            'DELIVERED' => __('Delivered'),
            'REQUIRES_SIGNATURE' => __('Requires signature'),
            'FAILED' => __('Delivery failed'),
            'RESCHEDULED' => __('Rescheduled'),
            'READY_FOR_PICKUP' => __('Ready for pickup'),
            'PICKED_UP' => __('Picked up'),
            'CONFIRM_LOCATION' => __('Confirm location'),
            'ARRIVED_AT_CITY_COORDINATION' => __('Arrived at city, coordinating delivery'),
            'ORDER_PLACED' => __('Order placed'),
            'PAYMENT_CONFIRMED' => __('Payment confirmed'),
            'PAYMENT_FAILED' => __('Payment failed'),
        ];
    }

    /**
     * Etiquetas humanas (traducibles) para cada canal.
     *
     * @return array<string, string>
     */
    private static function channels(): array
    {
        return [
            'FCM' => __('Push'),
            'TELEGRAM' => __('Telegram'),
            'EMAIL' => __('Email'),
            'SMS' => __('SMS'),
            'WHATSAPP' => __('WhatsApp'),
        ];
    }

    /**
     * Etiquetas humanas (traducibles) para cada condición de escalado.
     *
     * @return array<string, string>
     */
    private static function escalateConditions(): array
    {
        return [
            'NO_OPEN' => __('No open'),
            'ON_FAILURE' => __('On failure'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            // El tipo de mensaje es la clave (una regla por tipo): no se edita una vez creado.
            Select::make('message_type')
                ->label(__('Message type'))
                ->options(self::messageTypes())
                ->native(false)
                ->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('channels')
                ->label(__('Channels (in cascade order)'))
                ->options(self::channels())
                ->multiple()
                ->native(false)
                ->required()
                ->helperText(__('The selection order is the cascade order.')),
            Select::make('escalate_when')
                ->label(__('Escalate when'))
                ->options(self::escalateConditions())
                ->native(false)
                ->default(EscalateCondition::NoOpen->value)
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('message_type')
                    ->label(__('Message type'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => self::messageTypes()[$state] ?? $state)
                    ->color('info')
                    ->sortable(),
                TextColumn::make('channels')
                    ->label(__('Cascade'))
                    ->state(fn (MessageTypeRuleRecord $record): string => implode(
                        ' -> ',
                        array_map(static fn (string $c): string => self::channels()[$c] ?? $c, $record->channels),
                    ))
                    ->badge(),
                TextColumn::make('escalate_when')
                    ->label(__('Escalate when'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => self::escalateConditions()[$state] ?? $state)
                    ->color(static fn (string $state): string => $state === EscalateCondition::OnFailure->value ? 'danger' : 'gray'),
                TextColumn::make('updated_at')
                    ->label(__('Last update'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                self::resetAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ])
            ->defaultSort('message_type')
            ->emptyStateHeading(__('No custom rules yet'))
            ->emptyStateDescription(__('A rule decides which ways a message is tried, and in what order, until it reaches the customer. Without a custom rule a built-in default is used. Use the create button to add one.'))
            ->emptyStateIcon('heroicon-o-adjustments-horizontal');
    }

    /**
     * Acción "Reset to default": quita el override del tipo y lo devuelve a la cascada del ADR 006.
     *
     * No borra el Record con Eloquent (eso dejaría el override vivo en Configuración, que es la fuente de
     * verdad que lee el motor): despacha ResetMessageTypeRule al bus CQRS, que publica una versión nueva
     * de la clave sin el tipo y reproyecta la tabla de solo-estado. El historial queda preservado.
     */
    public static function resetAction(): Action
    {
        return Action::make('reset')
            ->label(__('Reset to default'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Reset to default cascade'))
            ->modalDescription(__('This message type will fall back to the default cascade. A new setting version is recorded; history is preserved.'))
            ->action(static function (MessageTypeRuleRecord $record): void {
                $actor = auth()->user()?->getAuthIdentifier();

                app(CommandBus::class)->dispatch(new ResetMessageTypeRule(
                    messageType: (string) $record->message_type,
                    createdBy: $actor !== null ? (string) $actor : null,
                ));
            });
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListMessageTypeRules::route('/'),
            'create' => CreateMessageTypeRule::route('/create'),
            'edit' => EditMessageTypeRule::route('/{record}/edit'),
        ];
    }
}
