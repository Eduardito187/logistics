<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use Logistics\Service\Application\Command\AssignTechnician\AssignTechnician;
use Logistics\Service\Application\Command\CancelServiceOrder\CancelServiceOrder;
use Logistics\Service\Application\Command\CreateServiceOrder\CreateServiceOrder;
use Logistics\Service\Application\Command\MarkServiceOnSite\MarkServiceOnSite;
use Logistics\Service\Application\Command\RescheduleServiceOrder\RescheduleServiceOrder;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrder;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceStatus;
use Logistics\Service\Domain\ValueObject\ServiceType;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource\Pages\ListServiceOrders;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource\Pages\ViewServiceOrder;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Admin de órdenes de servicio técnico (grupo Operations): agendar y seguir instalaciones, entregas,
 * despachos y reparaciones.
 *
 * Es una proyección de lectura sobre ServiceOrderRecord; toda MUTACIÓN de negocio (agendar, asignar,
 * marcar en sitio, resolver, reprogramar, cancelar) despacha un Command al CommandBus CQRS, nunca escribe
 * el record directo (respeta invariantes + outbox). Texto visible en inglés (regla 5); comentarios en
 * español (regla 6). Sin UUID visible: la orden se muestra por su código legible y el técnico por su
 * nombre (lectura read-only de users, sin dep composer).
 */
final class ServiceOrderResource extends Resource
{
    use OfficeOnly;

    protected static ?string $model = ServiceOrderRecord::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $recordTitleAttribute = 'code';

    // Tucado: se alcanza desde el hub de sección DispatchHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationLabel(): string
    {
        return __('Service orders');
    }

    public static function getNavigationSort(): int
    {
        return 40;
    }

    public static function getModelLabel(): string
    {
        return __('Service order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Service orders');
    }

    /**
     * Vista de detalle (solo lectura): código, tipo, cliente, dirección, origen, técnico, agenda y estado.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Service order'))
                ->schema([
                    TextEntry::make('code')
                        ->label(__('Code')),
                    TextEntry::make('type')
                        ->label(__('Type'))
                        ->formatStateUsing(static fn (string $state): string => self::typeLabel($state)),
                    TextEntry::make('customer_name')
                        ->label(__('Customer')),
                    TextEntry::make('address')
                        ->label(__('Address')),
                    TextEntry::make('technician_id')
                        ->label(__('Technician'))
                        ->formatStateUsing(static fn (?string $state): string => self::technicianName($state)),
                    TextEntry::make('origin_reference')
                        ->label(__('Origin'))
                        ->placeholder(__('Independent'))
                        ->formatStateUsing(static fn (?string $state, ServiceOrderRecord $record): string => self::originLabel($record)),
                    TextEntry::make('scheduled_date')
                        ->label(__('Scheduled date')),
                    TextEntry::make('window')
                        ->label(__('Window'))
                        ->formatStateUsing(static fn (string $state): string => self::windowLabel($state)),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->color(static fn (string $state): string => self::statusColor($state))
                        ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(static fn (ServiceOrderRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('code')
                    ->label(__('Code'))
                    ->searchable(),
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->formatStateUsing(static fn (string $state): string => self::typeLabel($state)),
                TextColumn::make('customer_name')
                    ->label(__('Customer'))
                    ->searchable(),
                TextColumn::make('technician_id')
                    ->label(__('Technician'))
                    ->formatStateUsing(static fn (?string $state): string => self::technicianName($state)),
                TextColumn::make('scheduled_date')
                    ->label(__('Scheduled date'))
                    ->date(),
                TextColumn::make('window')
                    ->label(__('Window'))
                    ->formatStateUsing(static fn (string $state): string => self::windowLabel($state)),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(static fn (string $state): string => self::statusColor($state))
                    ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(self::statusOptions())
                    ->native(false),
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(self::typeOptions())
                    ->native(false),
            ])
            ->headerActions([
                self::scheduleAction(),
            ])
            ->emptyStateHeading(__('No service orders yet'))
            ->emptyStateDescription(__('Service orders schedule technician visits such as installations and repairs. Schedule the first one to get started.'))
            ->emptyStateIcon('heroicon-o-wrench-screwdriver')
            ->recordActions([
                ViewAction::make(),
                self::assignTechnicianAction(),
                self::markOnSiteAction(),
                self::resolveAction(),
                self::rescheduleAction(),
                self::cancelAction(),
            ]);
    }

    /**
     * Agendar: despacha CreateServiceOrder. Acción de cabecera (reemplaza el CRUD de creación): arma el
     * Command desde el form y lo despacha por el bus, nunca escribe el record directo.
     */
    private static function scheduleAction(): Action
    {
        return Action::make('schedule')
            ->label(__('Schedule service order'))
            ->icon('heroicon-o-calendar-days')
            ->modalHeading(__('Schedule service order'))
            ->modalSubmitActionLabel(__('Schedule'))
            ->action(static function (array $data): void {
                self::dispatch(new CreateServiceOrder(
                    type: (string) ($data['type'] ?? ''),
                    customerName: (string) ($data['customer_name'] ?? ''),
                    address: (string) ($data['address'] ?? ''),
                    scheduledDate: (string) ($data['scheduled_date'] ?? ''),
                    window: (string) ($data['window'] ?? ''),
                    customerId: self::nullableString($data['customer_id'] ?? null),
                    originKind: self::nullableString($data['origin_kind'] ?? null),
                    originReference: self::nullableString($data['origin_reference'] ?? null),
                    technicianId: self::nullableString($data['technician_id'] ?? null),
                ), __('Service order scheduled'));
            })
            ->schema([
                Select::make('type')
                    ->label(__('Type'))
                    ->options(self::typeOptions())
                    ->native(false)
                    ->required(),
                TextInput::make('customer_name')
                    ->label(__('Customer'))
                    ->required(),
                TextInput::make('address')
                    ->label(__('Address'))
                    ->required(),
                Select::make('technician_id')
                    ->label(__('Technician'))
                    ->options(self::technicianOptions())
                    ->searchable()
                    ->native(false),
                DatePicker::make('scheduled_date')
                    ->label(__('Scheduled date'))
                    ->native(false)
                    ->required(),
                Select::make('window')
                    ->label(__('Window'))
                    ->options(self::windowOptions())
                    ->native(false)
                    ->required(),
                Select::make('origin_kind')
                    ->label(__('Origin type'))
                    ->options(self::originKindOptions())
                    ->native(false)
                    ->placeholder(__('Independent')),
                TextInput::make('origin_reference')
                    ->label(__('Origin reference'))
                    ->placeholder(__('Order or shipment reference')),
            ]);
    }

    /**
     * Asignar técnico: despacha AssignTechnician. Oculta en órdenes terminales.
     */
    private static function assignTechnicianAction(): Action
    {
        return Action::make('assignTechnician')
            ->label(__('Assign technician'))
            ->icon('heroicon-o-user-plus')
            ->color('gray')
            ->visible(static fn (ServiceOrderRecord $record): bool => !self::isTerminal($record))
            ->schema([
                Select::make('technician_id')
                    ->label(__('Technician'))
                    ->options(self::technicianOptions())
                    ->searchable()
                    ->native(false)
                    ->required(),
            ])
            ->action(static function (ServiceOrderRecord $record, array $data): void {
                self::dispatch(new AssignTechnician(
                    serviceOrderId: (string) $record->getKey(),
                    technicianId: (string) ($data['technician_id'] ?? ''),
                ), __('Technician assigned'));
            });
    }

    /**
     * Marcar en sitio: despacha MarkServiceOnSite. Visible si está agendada/reprogramada.
     */
    private static function markOnSiteAction(): Action
    {
        return Action::make('markOnSite')
            ->label(__('Mark on site'))
            ->icon('heroicon-o-map-pin')
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading(__('Mark technician on site'))
            ->visible(static fn (ServiceOrderRecord $record): bool => in_array(
                $record->status,
                [ServiceStatus::Scheduled->value, ServiceStatus::Rescheduled->value],
                true,
            ))
            ->action(static function (ServiceOrderRecord $record): void {
                self::dispatch(new MarkServiceOnSite(
                    serviceOrderId: (string) $record->getKey(),
                ), __('Marked on site'));
            });
    }

    /**
     * Resolver: despacha ResolveServiceOrder con la evidencia (foto + checklist). Visible si está en sitio.
     */
    private static function resolveAction(): Action
    {
        return Action::make('resolve')
            ->label(__('Resolve'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->modalHeading(__('Resolve service order'))
            ->modalSubmitActionLabel(__('Resolve'))
            ->visible(static fn (ServiceOrderRecord $record): bool => $record->status === ServiceStatus::OnSite->value)
            ->schema([
                Repeater::make('photos')
                    ->label(__('Evidence photos'))
                    ->schema([
                        TextInput::make('url')
                            ->label(__('Photo URL'))
                            ->required(),
                    ])
                    ->minItems(1)
                    ->defaultItems(1),
                Repeater::make('checklist')
                    ->label(__('Technical checklist'))
                    ->schema([
                        TextInput::make('label')
                            ->label(__('Check'))
                            ->required(),
                        Toggle::make('passed')
                            ->label(__('Passed'))
                            ->default(true),
                        TextInput::make('note')
                            ->label(__('Note')),
                    ])
                    ->defaultItems(0),
            ])
            ->action(static function (ServiceOrderRecord $record, array $data): void {
                /** @var list<array{url?: string}> $photoRows */
                $photoRows = array_values($data['photos'] ?? []);
                $photoUrls = array_values(array_filter(array_map(
                    static fn (array $row): string => (string) ($row['url'] ?? ''),
                    $photoRows,
                ), static fn (string $url): bool => $url !== ''));

                /** @var list<array{label?: string, passed?: bool, note?: string|null}> $checklistRows */
                $checklistRows = array_values($data['checklist'] ?? []);
                $checklist = array_map(static fn (array $row): array => [
                    'label' => (string) ($row['label'] ?? ''),
                    'passed' => (bool) ($row['passed'] ?? false),
                    'note' => self::nullableString($row['note'] ?? null),
                ], $checklistRows);

                self::dispatch(new ResolveServiceOrder(
                    serviceOrderId: (string) $record->getKey(),
                    photoUrls: $photoUrls,
                    checklist: $checklist,
                ), __('Service order resolved'));
            });
    }

    /**
     * Reprogramar: despacha RescheduleServiceOrder. Oculta en órdenes terminales.
     */
    private static function rescheduleAction(): Action
    {
        return Action::make('reschedule')
            ->label(__('Reschedule'))
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->modalHeading(__('Reschedule service order'))
            ->modalSubmitActionLabel(__('Reschedule'))
            ->visible(static fn (ServiceOrderRecord $record): bool => !self::isTerminal($record))
            ->schema([
                DatePicker::make('scheduled_date')
                    ->label(__('New date'))
                    ->native(false)
                    ->required(),
                Select::make('window')
                    ->label(__('Window'))
                    ->options(self::windowOptions())
                    ->native(false)
                    ->required(),
                Textarea::make('reason')
                    ->label(__('Reason'))
                    ->required(),
            ])
            ->action(static function (ServiceOrderRecord $record, array $data): void {
                self::dispatch(new RescheduleServiceOrder(
                    serviceOrderId: (string) $record->getKey(),
                    scheduledDate: (string) ($data['scheduled_date'] ?? ''),
                    window: (string) ($data['window'] ?? ''),
                    reason: (string) ($data['reason'] ?? ''),
                ), __('Service order rescheduled'));
            });
    }

    /**
     * Cancelar: despacha CancelServiceOrder. Oculta en órdenes terminales.
     */
    private static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading(__('Cancel service order'))
            ->modalSubmitActionLabel(__('Cancel service order'))
            ->visible(static fn (ServiceOrderRecord $record): bool => !self::isTerminal($record))
            ->schema([
                Textarea::make('reason')
                    ->label(__('Reason'))
                    ->required(),
            ])
            ->action(static function (ServiceOrderRecord $record, array $data): void {
                self::dispatch(new CancelServiceOrder(
                    serviceOrderId: (string) $record->getKey(),
                    reason: (string) ($data['reason'] ?? ''),
                ), __('Service order cancelled'));
            });
    }

    /**
     * Despacha un comando por el CommandBus y notifica el resultado (éxito o error de dominio).
     */
    private static function dispatch(Command $command, string $successTitle): void
    {
        try {
            /** @var CommandBus $bus */
            $bus = app(CommandBus::class);
            $bus->dispatch($command);

            Notification::make()->title($successTitle)->success()->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title(__('Could not complete the action'))
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * Nombre del técnico a partir de su id (lectura read-only de la tabla users, sin dep composer).
     */
    private static function technicianName(?string $technicianId): string
    {
        if ($technicianId === null || $technicianId === '') {
            return __('Unassigned');
        }

        $name = DB::table('users')->where('id', $technicianId)->value('name');

        return is_string($name) && $name !== '' ? $name : __('Unknown technician');
    }

    /**
     * Etiqueta del origen de la orden (pedido/envío) o "Independent" si no nace de nada.
     */
    private static function originLabel(ServiceOrderRecord $record): string
    {
        if ($record->origin_reference === null || $record->origin_reference === '') {
            return __('Independent');
        }
        $kind = $record->origin_kind !== null ? self::originKindOptions()[$record->origin_kind] ?? $record->origin_kind : '';

        return trim($kind.' '.$record->origin_reference);
    }

    private static function isTerminal(ServiceOrderRecord $record): bool
    {
        return in_array($record->status, [ServiceStatus::Resolved->value, ServiceStatus::Cancelled->value], true);
    }

    private static function typeLabel(string $state): string
    {
        return self::typeOptions()[$state] ?? $state;
    }

    private static function windowLabel(string $state): string
    {
        return self::windowOptions()[$state] ?? $state;
    }

    private static function statusLabel(string $state): string
    {
        return self::statusOptions()[$state] ?? $state;
    }

    private static function statusColor(string $state): string
    {
        return match ($state) {
            ServiceStatus::Resolved->value => 'success',
            ServiceStatus::OnSite->value => 'info',
            ServiceStatus::Scheduled->value => 'primary',
            ServiceStatus::Rescheduled->value => 'warning',
            ServiceStatus::Cancelled->value => 'danger',
            default => 'gray',
        };
    }

    /**
     * Opciones de técnicos para selects: id => nombre (datos reales de users; valor id, label nombre).
     *
     * @return array<string, string>
     */
    private static function technicianOptions(): array
    {
        $options = [];
        foreach (DB::table('users')->orderBy('name')->get(['id', 'name']) as $row) {
            $options[(string) $row->id] = (string) $row->name;
        }

        return $options;
    }

    /**
     * Mapa estado => etiqueta (reutilizado por los segmentos del listado y los filtros).
     *
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        $options = [];
        foreach (ServiceStatus::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $options = [];
        foreach (ServiceType::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function originKindOptions(): array
    {
        $options = [];
        foreach (ServiceOriginKind::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * Ventanas horarias de la agenda (configurables; por ahora un mapa fijo legible).
     *
     * @return array<string, string>
     */
    private static function windowOptions(): array
    {
        return [
            'morning' => __('Morning'),
            'afternoon' => __('Afternoon'),
            'evening' => __('Evening'),
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListServiceOrders::route('/'),
            'view' => ViewServiceOrder::route('/{record}'),
        ];
    }
}
