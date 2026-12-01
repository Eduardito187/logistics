<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\Outbox;

use DateTimeImmutable;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Tracking\Application\Command\AdvanceTracking\AdvanceTracking;
use Logistics\Tracking\Application\Command\ProjectExecutionEvent\ProjectExecutionEvent;
use Logistics\Tracking\Application\Command\ProjectUnitExecutionEvent\ProjectUnitExecutionEvent;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * Reactor outbox: traduce los hechos de EJECUCIÓN por envío (cargado, salida, entregado, fallido) al
 * avance del seguimiento. Lee el `shipment_id` del payload (el aggregateId del evento de execution es el
 * delivery, no el envío) y despacha ProjectExecutionEvent, que mapea el tipo a estado visible y aplica de
 * forma tolerante (saltea lo que no corresponde al estado actual).
 *
 * Para la entrega PARCIAL, además proyecta a cada bulto del lote como ENTREGADO (ProjectUnitExecutionEvent
 * uno por bulto, con el ID del payload). Así el read model per-bulto refleja cuáles se entregaron.
 */
final readonly class ProjectExecutionTracking implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        $payload = $message->payload();
        $shipmentId = is_string($payload['shipment_id'] ?? null) ? $payload['shipment_id'] : '';
        if ($shipmentId === '') {
            return;
        }

        $occurredAt = $this->occurredAt($message);

        $eventType = $message->eventName();

        // La resolución de un fallo traduce según la salida elegida:
        //   RESCHEDULED → Rescheduled, RETRY_TODAY → OnTheWay, RETURN_TO_WAREHOUSE → no cambia tracking.
        if ($eventType === 'execution.delivery_failure_resolved') {
            $this->projectFailureResolution($payload, $shipmentId, $occurredAt);

            return;
        }

        $this->commandBus->dispatch(new ProjectExecutionEvent(
            executionEventType: $eventType,
            shipmentId: $shipmentId,
            occurredAt: $occurredAt,
        ));

        if ($eventType === 'execution.shipment_partially_delivered') {
            $this->projectPartialUnits($payload, $shipmentId, $occurredAt);
        }
    }

    /**
     * Proyecta la resolución de un fallo al estado visible:
     *   RESCHEDULED → Rescheduled (misma transición que `RescheduledOnReschedule`)
     *   RETRY_TODAY → OnTheWay (el chofer va a reintentar, mapea a en-camino)
     *   RETURN_TO_WAREHOUSE → no cambia el estado visible (el envío se queda en Failed)
     *
     * Mapea a un evento de ejecución conocido por `VisibleStatus::fromExecutionEvent()` para reutilizar
     * la proyección tolerante de `ProjectExecutionEvent` (upsert, cascada de paradas, etc.).
     */
    /**
     * @param array<string, mixed> $payload
     */
    private function projectFailureResolution(array $payload, string $shipmentId, string $occurredAt): void
    {
        $resolution = is_string($payload['resolution'] ?? null) ? strtoupper($payload['resolution']) : '';

        // execution.shipment_departed → OnTheWay (en fromExecutionEvent); para Rescheduled no hay
        // mapeo en fromExecutionEvent, así que usamos el evento que YA arranca la secuencia del
        // reintento (rescheduled → processing → in_progress). Solo el primer paso:
        $syntheticEvent = match ($resolution) {
            'RETRY_TODAY' => 'execution.shipment_departed',
            default => null,
        };

        if ($syntheticEvent !== null) {
            $this->commandBus->dispatch(new ProjectExecutionEvent(
                executionEventType: $syntheticEvent,
                shipmentId: $shipmentId,
                occurredAt: $occurredAt,
            ));

            return;
        }

        // RESCHEDULED: no pasa por ProjectExecutionEvent (no tiene mapeo en fromExecutionEvent); en
        // su lugar despacha AdvanceTracking con Rescheduled, el mismo comando que RescheduledOnReschedule.
        if ($resolution === 'RESCHEDULED') {
            $this->commandBus->dispatch(new AdvanceTracking(
                status: VisibleStatus::Rescheduled,
                shipmentId: $shipmentId,
            ));
        }
    }

    /**
     * Proyecta los bultos entregados en ESTE lote (delivered_unit_ids del payload) como DELIVERED en el
     * read model per-bulto. Solo los de este lote, NO todos los del envío.
     */
    /**
     * @param array<string, mixed> $payload
     */
    private function projectPartialUnits(array $payload, string $shipmentId, string $occurredAt): void
    {
        $unitIds = $payload['delivered_unit_ids'] ?? [];
        if (!is_array($unitIds)) {
            return;
        }

        foreach ($unitIds as $unitId) {
            if (!is_string($unitId) || trim($unitId) === '') {
                continue;
            }

            $this->commandBus->dispatch(new ProjectUnitExecutionEvent(
                executionEventType: 'execution.shipment_delivered',
                shipmentId: $shipmentId,
                unitId: $unitId,
                occurredAt: $occurredAt,
            ));
        }
    }

    /**
     * Momento del hecho de ejecución (alimenta `delivered_at`). El mensaje del outbox no persiste el
     * `occurredAt` del evento de dominio, así que se prefiere un `occurred_at` (o `delivered_at`) explícito
     * del payload si el emisor lo trae; si no, el `created_at` del mensaje, que se graba en la MISMA
     * transacción que el hecho (RecordDomainEvents), así que coincide con él salvo capturas offline.
     */
    private function occurredAt(OutboxMessage $message): string
    {
        $payload = $message->payload();
        foreach (['occurred_at', 'delivered_at'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return $message->createdAt()->format(DateTimeImmutable::ATOM);
    }
}
