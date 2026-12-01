<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Dispatch;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Throwable;

/**
 * Reactor outbox: cuando un envío SALE en ruta (`execution.shipment_departed`) y su pedido NO tiene ninguna
 * etiqueta emitida, avisa al supervisor (red de seguridad del Hueco de etiquetas).
 *
 * No bloquea la salida —eso es un gate síncrono opcional en MarkShipmentDepartedHandler, apagado por default—:
 * acá solo AVISA. Con la auto-emisión (reactor EmitLabelsOnRouteStopAttached) + el barrido horario, esto casi
 * nunca debería dispararse; cuando lo hace, señala un pedido que salió a la calle sin etiqueta (el chofer no
 * imprime) para que operaciones actúe.
 *
 * Tolerante (no rompe el drenado del outbox) e idempotente: un solo aviso por envío (dedup por envío+tipo), y
 * la reentrega at-least-once del outbox no duplica. Lectura cruzada fail-open: ante error leyendo etiquetas NO
 * avisa (no se asume «falta» por un problema de infraestructura).
 */
final readonly class AlertSupervisorOnDispatchWithoutLabels implements MessageDispatcher
{
    public function __construct(
        private NotificationRepository $notifications,
        private CommandBus $commandBus,
        private ?string $supervisorEmail,
        private ?string $supervisorPhone,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'execution.shipment_departed') {
            return;
        }

        $shipmentId = $this->extractShipmentId($message);
        if ($shipmentId === null) {
            return;
        }

        Log::warning('labels.dispatch_without_labels', ['shipment_id' => $shipmentId]);

        $this->commandBus->dispatch(new QueueNotification(
            $shipmentId,
            MessageType::SupervisorIncident->value,
            $this->supervisorEmail,
            $this->supervisorPhone,
        ));
    }

    private function extractShipmentId(OutboxMessage $message): ?string
    {
        $payload = $message->payload();
        $shipmentId = is_string($payload['shipment_id'] ?? null) ? $payload['shipment_id'] : '';
        if ($shipmentId === '') {
            return null;
        }

        if ($this->hasLabels($shipmentId)) {
            return null;
        }

        if ($this->notifications->existsForShipmentAndType($shipmentId, MessageType::SupervisorIncident)) {
            return null;
        }

        return $shipmentId;
    }

    private function hasLabels(string $shipmentId): bool
    {
        try {
            return DB::table('labels_emitted as l')
                ->join('shipments as s', function ($join): void {
                    $join->on('l.order_id', '=', 's.order_reference')
                        ->orOn('l.order_id', '=', 's.external_id');
                })
                ->where('s.id', $shipmentId)
                ->exists();
        } catch (Throwable) {
            return true;
        }
    }
}
