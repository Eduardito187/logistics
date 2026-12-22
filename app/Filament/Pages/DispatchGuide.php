<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Logistics\Execution\Application\Command\MarkShipmentDeparted\MarkShipmentDeparted;
use Logistics\Execution\Domain\ValueObject\DeliveryStatus;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryRecord;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * «Modo simple» — Fase 3: ASISTENTE GUIADO de la tarea DESPACHAR, pensado para quien jamás usó una
 * computadora. No es un cockpit ni un CRUD: es un camino de UNA decisión por pantalla, con botones grandes
 * y lenguaje llano, que termina enviando el camión a la calle.
 *
 * Tres pasos: (1) elegir el día, (2) ver la lista grande y legible de entregas listas para salir ese día
 * (estados Prepared/Loaded, con pedido, cliente, dirección y placa — NUNCA UUIDs), y (3) confirmar y
 * despachar. El botón final despacha MarkShipmentDeparted por el CommandBus (Presentation → Application,
 * nunca Infrastructure ni Domain directo), igual que el cockpit de última milla. La LECTURA de la cola es
 * solo presentación y tolera que la tabla no exista (patrón del cockpit): devuelve una cola vacía.
 *
 * Fuera del menú (es un destino de tarjeta del Modo simple, no un ítem de navegación). Solo oficina
 * (admin/supervisor) por el trait OfficeOnly. Cada texto visible en inglés (regla 5); comentarios en español.
 */
final class DispatchGuide extends Page
{
    use TuckedUnderHub;
    use OfficeOnly;

    // Destino de tarjeta del Modo simple, no un ítem de menú: ruta propia y fuera de la navegación.
    protected static string $routePath = '/dispatch-guide';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';

    protected string $view = 'filament.pages.dispatch-guide';

    /** Paso actual del asistente (1 = día, 2 = lista, 3 = confirmación). Una decisión por pantalla. */
    public int $step = 1;

    /** Día a despachar (YYYY-MM-DD). Por defecto hoy; se fija en mount(). */
    public string $day = '';

    /** Pedido (shipment_id) elegido en el paso 2 para confirmar y despachar en el paso 3. */
    public ?string $selectedShipmentId = null;

    // Fuera del menú: es una tarjeta del Modo simple, no un ítem de navegación.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function getTitle(): string
    {
        return __('Dispatch — step by step');
    }

    // El asistente dibuja su propio encabezado por paso; se suprime el header por defecto.
    public function getHeading(): string
    {
        return '';
    }

    /** Día por defecto = hoy. */
    public function mount(): void
    {
        $this->day = now()->toDateString();
    }

    // ---------------------------------------------------------------------------------------------
    // Navegación del asistente (wire:click). Avanzar/retroceder/reiniciar; una decisión por pantalla.
    // ---------------------------------------------------------------------------------------------

    /** Avanza un paso (tope en 3). */
    public function nextStep(): void
    {
        if ($this->step < 3) {
            $this->step++;
        }
    }

    /** Retrocede un paso (piso en 1). */
    public function previousStep(): void
    {
        if ($this->step > 1) {
            $this->step--;
        }
    }

    /** Vuelve al inicio: paso 1, sin pedido elegido. */
    public function restart(): void
    {
        $this->step = 1;
        $this->selectedShipmentId = null;
    }

    /** Elige un pedido en el paso 2 y pasa a la pantalla de confirmación (paso 3). */
    public function chooseShipment(string $shipmentId): void
    {
        $this->selectedShipmentId = $shipmentId;
        $this->step = 3;
    }

    // ---------------------------------------------------------------------------------------------
    // Lectura (solo presentación): cola de entregas listas para salir el día elegido.
    // ---------------------------------------------------------------------------------------------

    /**
     * Datos de la vista: las entregas listas para despachar y el pedido elegido ya enriquecido.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'deliveries' => $this->deliveries(),
            'selected' => $this->selectedRow(),
        ];
    }

    /**
     * Entregas listas para salir el día elegido: estados Prepared/Loaded cuyo pedido tiene ese día de
     * entrega. Enriquecidas con datos legibles (pedido, cliente, dirección, placa); nunca UUIDs. Tolera
     * que la tabla no exista todavía (entorno sin migrar): devuelve una cola vacía, como el cockpit.
     *
     * @return list<array<string, mixed>>
     */
    public function deliveries(): array
    {
        if (!Schema::hasTable('execution_deliveries')) {
            return [];
        }

        $ready = [DeliveryStatus::Prepared->value, DeliveryStatus::Loaded->value];

        try {
            $records = DeliveryRecord::query()
                ->with(['shipment', 'vehicle'])
                ->whereIn('status', $ready)
                // Solo las del día elegido: el pedido guarda la fecha prometida de entrega.
                ->whereHas('shipment', function (Builder $query): void {
                    $query->where('delivery_date', $this->day);
                })
                ->limit(500)
                ->get();
        } catch (\Throwable) {
            return [];
        }

        return array_values($records
            ->map(fn (DeliveryRecord $record): array => $this->row($record))
            ->all());
    }

    /**
     * El pedido elegido en el paso 2, ya enriquecido para la pantalla de confirmación; null si ninguno.
     *
     * @return array<string, mixed>|null
     */
    public function selectedRow(): ?array
    {
        if ($this->selectedShipmentId === null) {
            return null;
        }

        foreach ($this->deliveries() as $row) {
            if (($row['shipment_id'] ?? null) === $this->selectedShipmentId) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Mapea una entrega a una fila legible: referencia del pedido, cliente, dirección y placa. Nunca expone
     * UUIDs; los huecos caen a null (el blade pinta '—').
     *
     * @return array<string, mixed>
     */
    private function row(DeliveryRecord $record): array
    {
        $shipment = $record->shipment;
        $vehicle = $record->vehicle;

        return [
            'shipment_id' => $record->shipment_id,
            'order' => $shipment->external_id ?? null,
            'customer' => $shipment->customer_name ?? null,
            'address' => $shipment->address_text ?? null,
            'vehicle' => $vehicle->plate ?? null,
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Acción (CQRS): despacha el Command por el CommandBus, como el cockpit de última milla.
    // ---------------------------------------------------------------------------------------------

    /**
     * Despacha el pedido elegido: marca que el camión SALIÓ con el envío (MarkShipmentDeparted). Es la
     * acción de despacho más natural y conservadora de los comandos disponibles: por pedido, sin pedir
     * datos de contexto (solo shipmentId + hora), mueve la entrega a «en tránsito» y es idempotente en el
     * agregado. StartDriverRoute operaría por vehículo (no por pedido) y encajaba peor en «una decisión por
     * pantalla»; RecordProofOfDelivery CIERRA la entrega, que es el otro extremo del día.
     */
    public function dispatchSelected(): void
    {
        $shipmentId = $this->selectedShipmentId;
        if ($shipmentId === null || $shipmentId === '') {
            return;
        }

        $this->dispatchCommand(
            new MarkShipmentDeparted(
                shipmentId: $shipmentId,
                occurredAt: now()->toIso8601String(),
            ),
            __('The truck is on its way'),
        );

        // Despachado: se vuelve al inicio para seguir con el siguiente pedido.
        $this->restart();
    }

    /**
     * Despacha un comando por el CommandBus y notifica el resultado. No se llama `dispatch` a propósito:
     * ese nombre ya lo usa Livewire para emitir eventos de navegador.
     */
    private function dispatchCommand(Command $command, string $successTitle): void
    {
        try {
            /** @var CommandBus $bus */
            $bus = app(CommandBus::class);
            $bus->dispatch($command);

            Notification::make()
                ->title($successTitle)
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title(__('Could not dispatch the order'))
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /** Nombre del usuario (vacío → sin nombre) para el saludo del asistente. */
    public function greetingName(): string
    {
        $user = Auth::user();
        $name = $user instanceof User ? trim((string) $user->name) : '';

        return $name === '' ? '' : explode(' ', $name)[0];
    }
}
