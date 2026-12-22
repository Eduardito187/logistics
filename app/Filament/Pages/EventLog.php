<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Logistics\Access\Presentation\Filament\Concerns\AdminOnly;
use Logistics\Outbox\Application\EventLog\EntityTimelineView;
use Logistics\Outbox\Application\Query\GetEntityTimeline\GetEntityTimelineQuery;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Outbox\Infrastructure\Persistence\Eloquent\OutboxMessageRecord;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Event Log — read-only business event timeline for support and compliance.
 *
 * Soporte busca una entidad (order / shipment / vehicle…) por su tipo + id y ve, en una línea de tiempo
 * inmutable y cronológica, TODO lo que le pasó: cada hecho de dominio queda registrado en el outbox
 * (`outbox_messages`). Este panel SOLO LEE ese registro por el QueryBus (GetEntityTimeline); no edita ni
 * reencola nada — para operar sobre la cola está el panel de Outbox messages.
 *
 * El id del agregado es un UUID técnico: en una herramienta de soporte es aceptable mostrarlo tal cual. El
 * tipo de entidad se elige de los tipos realmente presentes en el outbox, con su etiqueta humanizada.
 *
 * Admin-only y fuera del menú: se llega por ⌘K o desde el hub «Integrations & system». Todo texto en inglés.
 */
final class EventLog extends Page implements HasForms, HasTable
{
    use AdminOnly;
    use InteractsWithForms;
    use InteractsWithTable;
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clock';

    protected string $view = 'filament.pages.event-log';

    /** Tipo de agregado seleccionado (p. ej. `shipments.shipment`); null = aún sin elegir. */
    public ?string $aggregateType = null;

    /** Id del agregado a consultar (UUID técnico). */
    public ?string $aggregateId = null;

    // Fuera del menú: su hogar es el hub «Integrations & system». Alcanzable por ⌘K y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Event log');
    }

    public function getTitle(): string
    {
        return __('Event log');
    }

    public function getHeading(): string
    {
        return __('Event log');
    }

    public function getSubheading(): string
    {
        return __('Immutable, chronological timeline of everything that happened to one entity — read from the outbox for support and compliance.');
    }

    /**
     * Opciones de tipo de entidad: los tipos realmente presentes en el outbox, con etiqueta humanizada.
     *
     * @return array<string, string>
     */
    public function aggregateTypeOptions(): array
    {
        /** @var list<string> $types */
        $types = OutboxMessageRecord::query()
            ->select('aggregate_type')
            ->distinct()
            ->orderBy('aggregate_type')
            ->pluck('aggregate_type')
            ->all();

        $options = [];
        foreach ($types as $type) {
            $options[$type] = $this->humanizeType($type);
        }

        return $options;
    }

    /** ¿Hay una entidad seleccionada (tipo + id) lista para consultar? */
    public function hasQuery(): bool
    {
        return $this->aggregateType !== null && $this->aggregateType !== ''
            && $this->aggregateId !== null && trim($this->aggregateId) !== '';
    }

    /**
     * Tabla del timeline: paginada por SQL (LIMIT/OFFSET + COUNT) en la capa de lectura, resuelta por el
     * QueryBus con GetEntityTimeline. Cada página pedida por Filament se traduce a una página de la query.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage): LengthAwarePaginator => $this->timelineRecords($page, $recordsPerPage))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('When'))
                    ->dateTime()
                    ->description(fn (array $record): string => (string) ($record['event_name'] ?? '')),
                TextColumn::make('event_label')
                    ->label(__('Event'))
                    ->weight('medium'),
                TextColumn::make('payload_summary')
                    ->label(__('Details'))
                    ->placeholder(__('No details'))
                    ->wrap()
                    ->limit(120),
                TextColumn::make('status')
                    ->label(__('Delivery'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $this->statusLabel((string) $state))
                    ->color(fn (mixed $state): string => $this->statusColor((string) $state)),
                TextColumn::make('dispatched_at')
                    ->label(__('Dispatched at'))
                    ->dateTime()
                    ->placeholder(__('Not dispatched')),
            ])
            ->paginated([25, 50, 100])
            ->emptyStateHeading(fn (): string => $this->hasQuery()
                ? __('No events for this entity.')
                : __('Choose an entity type and enter its id to see its timeline.'))
            ->emptyStateIcon('heroicon-o-clock');
    }

    /**
     * Resuelve la página pedida por la tabla llamando a GetEntityTimeline. Devuelve un paginator con las
     * entradas ya proyectadas a arrays (clave estable por event_id).
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function timelineRecords(int $page, int $recordsPerPage): LengthAwarePaginator
    {
        if (!$this->hasQuery()) {
            return new LengthAwarePaginator([], 0, $recordsPerPage, $page);
        }

        /** @var EntityTimelineView $view */
        $view = app(QueryBus::class)->ask(new GetEntityTimelineQuery(
            (string) $this->aggregateType,
            trim((string) $this->aggregateId),
            $page,
            $recordsPerPage,
        ));

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($view->entries as $entry) {
            $records['event:'.$entry->eventId] = $entry->toArray();
        }

        return new LengthAwarePaginator($records, $view->total, $recordsPerPage, $page);
    }

    /** Etiqueta humana del tipo de agregado: último segmento tras el punto, humanizado. */
    private function humanizeType(string $type): string
    {
        $last = $type;
        $pos = strrpos($type, '.');
        if ($pos !== false) {
            $last = substr($type, $pos + 1);
        }

        return ucfirst(str_replace('_', ' ', $last));
    }

    /** Etiqueta legible del estado de despacho del evento. */
    private function statusLabel(string $state): string
    {
        return match ($state) {
            OutboxStatus::Pending->value => __('Pending'),
            OutboxStatus::Failed->value => __('Failed'),
            OutboxStatus::Dispatched->value => __('Dispatched'),
            OutboxStatus::DeadLettered->value => __('Dead-lettered'),
            default => $state,
        };
    }

    /** Color del badge de estado, paleta semántica de Filament. */
    private function statusColor(string $state): string
    {
        return match ($state) {
            OutboxStatus::Dispatched->value => 'success',
            OutboxStatus::Failed->value => 'warning',
            OutboxStatus::DeadLettered->value => 'danger',
            default => 'gray',
        };
    }
}
