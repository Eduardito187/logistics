<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Logistics\Inbound\Application\Command\LabelReceivedUnits\LabelReceivedUnits;
use Logistics\Inbound\Application\Command\RecordArrival\RecordArrival;
use Logistics\Inbound\Application\Command\ScheduleAsn\ScheduleAsn;
use Logistics\Inbound\Application\Query\ListAsns\ListAsns;
use Logistics\Inbound\Application\ReadModel\AsnView;
use Logistics\Inbound\Domain\ValueObject\AsnStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Asistente guiado «Modo simple» para la tarea RECIBIR mercadería. Pensado para quien jamás usó una
 * computadora: UNA decisión por pantalla, botones grandes, lenguaje llano y cero jerga.
 *
 * No es un CRUD ni un cockpit denso: acompaña paso a paso el ciclo de vida del ASN
 * (Announced → Scheduled → Arrived → Receiving → Received) mostrando en cada envío SOLO la acción que
 * corresponde a su estado. Imita a InboundBoard: lee por el QueryBus (ListAsns) y despacha por el
 * CommandBus (Presentation → Application, nunca Infrastructure/Domain), con lectura read-only tolerante
 * de nombres de seller y almacén para no exponer UUIDs.
 *
 * Fuera del menú (es un destino de tarjeta del Modo simple, no un ítem de navegación). Texto visible en
 * inglés (regla 5); comentarios en español (regla 6).
 */
final class ReceiveGuide extends Page
{
    use TuckedUnderHub;
    use OfficeOnly;

    // Fuera del menú lateral: se llega por la tarjeta del Modo simple, no por navegación.
    protected static string $routePath = '/receive-guide';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected string $view = 'filament.pages.receive-guide';

    // Paso actual del asistente: 1 explicar, 2 elegir envío, 3 acción según estado, 4 listo.
    public int $step = 1;

    // Envío elegido en el paso 2 (y sus datos legibles, para mostrarlos sin volver a consultar).
    public ?string $selectedAsnId = null;

    public ?string $selectedStatus = null;

    public ?string $selectedSeller = null;

    public ?string $selectedWarehouse = null;

    // Datos simples de la cita (paso 3, solo cuando el envío está anunciado y hay que agendar).
    public ?string $scheduleDate = null;

    public ?string $scheduleStart = null;

    public ?string $scheduleEnd = null;

    // Este asistente nunca aparece en el menú: es un destino de tarjeta del Modo simple.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function getTitle(): string
    {
        return __('Receive goods — step by step');
    }

    // El encabezado propio del asistente hace de título; se suprime el header por defecto.
    public function getHeading(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'counts' => $this->counts(),
            'pending' => $this->pendingRows(),
            'selectedAction' => $this->selectedAction(),
        ];
    }

    // --- Navegación del asistente (botones grandes por wire:click) ---

    /** Avanza una pantalla (tope en 4). */
    public function nextStep(): void
    {
        $this->step = min(4, $this->step + 1);
    }

    /** Retrocede una pantalla (piso en 1). */
    public function previousStep(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    /** Vuelve a empezar: limpia la selección y regresa a la primera pantalla. */
    public function restart(): void
    {
        $this->step = 1;
        $this->selectedAsnId = null;
        $this->selectedStatus = null;
        $this->selectedSeller = null;
        $this->selectedWarehouse = null;
        $this->scheduleDate = null;
        $this->scheduleStart = null;
        $this->scheduleEnd = null;
    }

    /**
     * Paso 2 → 3: fija el envío elegido (con sus datos legibles) y pasa a la pantalla de acción.
     */
    public function selectAsn(string $asnId, string $status, string $seller, string $warehouse): void
    {
        $this->selectedAsnId = $asnId;
        $this->selectedStatus = $status;
        $this->selectedSeller = $seller;
        $this->selectedWarehouse = $warehouse;
        // Valor cómodo por defecto para agendar: hoy. Las horas las elige la persona.
        $this->scheduleDate = now()->format('Y-m-d');
        $this->step = 3;
    }

    // --- Acciones del paso 3 (una sola, la que corresponde al estado del envío) ---

    /** Agenda la cita del envío anunciado con la fecha y horas simples elegidas. */
    public function scheduleAsn(): void
    {
        if ($this->selectedAsnId === null) {
            return;
        }

        $this->dispatchCommand(new ScheduleAsn(
            asnId: $this->selectedAsnId,
            appointmentDate: (string) $this->scheduleDate,
            startTime: substr((string) $this->scheduleStart, 0, 5),
            endTime: substr((string) $this->scheduleEnd, 0, 5),
        ), __('The appointment was saved.'));
    }

    /** Registra que el camión del envío ya llegó al almacén. */
    public function recordArrival(): void
    {
        if ($this->selectedAsnId === null) {
            return;
        }

        $this->dispatchCommand(
            new RecordArrival(asnId: $this->selectedAsnId),
            __('We noted the truck has arrived.'),
        );
    }

    /** Etiqueta las unidades recibidas del envío (punto de convergencia). */
    public function labelUnits(): void
    {
        if ($this->selectedAsnId === null) {
            return;
        }

        $this->dispatchCommand(
            new LabelReceivedUnits(asnId: $this->selectedAsnId),
            __('The labels are ready.'),
        );
    }

    /**
     * Cuál es la acción natural del envío elegido, según su estado: agendar (anunciado), registrar llegada
     * (agendado) o etiquetar (llegó / en recepción). Null si no hay envío o su estado no admite acción aquí.
     *
     * @return array{key: string, title: string, lead: string, button: string}|null
     */
    public function selectedAction(): ?array
    {
        if ($this->selectedStatus === null) {
            return null;
        }

        $status = AsnStatus::tryFrom($this->selectedStatus);

        return match ($status) {
            AsnStatus::Announced => [
                'key' => 'schedule',
                'title' => __('Set a day and time for this delivery'),
                'lead' => __('Pick the day the truck will come and the hours it can unload.'),
                'button' => __('Save the appointment'),
            ],
            AsnStatus::Scheduled => [
                'key' => 'arrival',
                'title' => __('Has the truck arrived?'),
                'lead' => __('Press the button only when the truck is already at the warehouse.'),
                'button' => __('Yes, the truck is here'),
            ],
            AsnStatus::Arrived, AsnStatus::Receiving => [
                'key' => 'label',
                'title' => __('Print the labels for what arrived'),
                'lead' => __('This makes a label for every item received, so it can be found later.'),
                'button' => __('Make the labels'),
            ],
            default => null,
        };
    }

    /**
     * Conteo simple de envíos por etapa, para el resumen en lenguaje llano de la primera pantalla.
     *
     * @return array{toSchedule: int, toArrive: int, receiving: int}
     */
    private function counts(): array
    {
        $rows = $this->pendingRows();

        $toSchedule = 0;
        $toArrive = 0;
        $receiving = 0;
        foreach ($rows as $row) {
            match ((string) $row['status']) {
                AsnStatus::Announced->value => $toSchedule++,
                AsnStatus::Scheduled->value => $toArrive++,
                default => $receiving++,
            };
        }

        return ['toSchedule' => $toSchedule, 'toArrive' => $toArrive, 'receiving' => $receiving];
    }

    /**
     * Envíos sobre los que la persona puede actuar hoy, en orden del flujo (por agendar → por llegar →
     * en recepción). Se arma desde el lado de consulta CQRS (QueryBus → ListAsns por estado).
     *
     * @return list<array<string, mixed>>
     */
    private function pendingRows(): array
    {
        /** @var QueryBus $queries */
        $queries = app(QueryBus::class);

        $statuses = [AsnStatus::Announced, AsnStatus::Scheduled, AsnStatus::Arrived, AsnStatus::Receiving];

        $rows = [];
        foreach ($statuses as $status) {
            /** @var list<AsnView> $asns */
            $asns = $queries->ask(new ListAsns(status: $status->value));
            foreach ($asns as $asn) {
                $rows[] = $this->row($asn);
            }
        }

        return $rows;
    }

    /**
     * Mapea un ASN a una fila legible: seller (nombre), almacén (nombre), cita y etapa. Nunca expone UUIDs.
     *
     * @return array<string, mixed>
     */
    private function row(AsnView $asn): array
    {
        $appointment = null;
        if ($asn->appointment !== null) {
            $appointment = $asn->appointment['date'].' '.$asn->appointment['time_slot'];
        }

        return [
            'id' => $asn->id,
            'seller' => $this->sellerName($asn->sellerId),
            'warehouse' => $this->warehouseName($asn->warehouseId),
            'appointment' => $appointment,
            'status' => $asn->status,
            'stage' => $this->stageLabel($asn->status),
        ];
    }

    /**
     * Etiqueta llana de la etapa (no el nombre técnico del estado), para que se entienda sin jerga.
     */
    private function stageLabel(string $status): string
    {
        return match (AsnStatus::tryFrom($status)) {
            AsnStatus::Announced => __('Needs a day and time'),
            AsnStatus::Scheduled => __('Waiting for the truck'),
            AsnStatus::Arrived, AsnStatus::Receiving => __('Ready to label'),
            default => __('In progress'),
        };
    }

    /**
     * Despacha un comando por el CommandBus, avisa y pasa a la pantalla de «listo». No se llama `dispatch`
     * (colisiona con Livewire). Tolerante: si algo falla, lo explica en llano y no rompe el asistente.
     */
    private function dispatchCommand(Command $command, string $successTitle): void
    {
        try {
            /** @var CommandBus $bus */
            $bus = app(CommandBus::class);
            $bus->dispatch($command);

            Notification::make()->title($successTitle)->success()->send();
            $this->step = 4;
        } catch (\Throwable $e) {
            Notification::make()
                ->title(__('We could not finish that. Please try again.'))
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /** @var array<string, string>|null Caché por request de id de almacén → nombre (network_nodes). */
    private ?array $warehouseNames = null;

    /**
     * Nombre legal del seller (lectura read-only de la tabla sellers, sin dep composer). Cae a una
     * etiqueta legible si el seller no está; nunca muestra el UUID.
     */
    private function sellerName(string $sellerId): string
    {
        try {
            $name = DB::table('sellers')->where('id', $sellerId)->value('legal_name');
        } catch (\Throwable) {
            $name = null;
        }

        return is_string($name) && $name !== '' ? $name : __('Unknown supplier');
    }

    /**
     * Nombre legible del almacén (node de network), resuelto en lote y cacheado por request para evitar
     * N+1. Lectura cross-context read-only (sin dep composer); nunca muestra el UUID. Cae a etiqueta legible.
     */
    private function warehouseName(string $warehouseId): string
    {
        if ($this->warehouseNames === null) {
            $map = [];
            try {
                foreach (DB::table('network_nodes')->get(['id', 'name']) as $row) {
                    $map[(string) $row->id] = (string) $row->name;
                }
            } catch (\Throwable) {
                $map = [];
            }
            $this->warehouseNames = $map;
        }

        return $this->warehouseNames[$warehouseId] ?? __('Unknown warehouse');
    }
}
