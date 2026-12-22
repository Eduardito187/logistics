<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Dispatch;

use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Throwable;

/**
 * Reacción de NOTIFICACIONES ante una alerta de salud de operaciones (ops.health_alert) que llega por el
 * outbox: avisa al SUPERVISOR de operaciones (aviso interno SupervisorIncident) de que un latido de salud
 * —outbox, almacén, …— pasó a un estado no sano, para que intervenga. Es el aviso proactivo que faltaba a
 * los comandos de salud, que hasta ahora solo logeaban y devolvían un código de salida.
 *
 * Idempotente: de-duplica por (check, día) con una clave sintética como ancla de la notificación, de modo
 * que varias corridas no-sanas del mismo check el mismo día —y la reentrega at-least-once del outbox— no
 * repiten el aviso. Fail-open: ante un error leyendo el estado de notificaciones NO avisa. Tolerante: nunca
 * rompe el drenado del outbox.
 */
final readonly class OpsHealthAlertDispatcher implements MessageDispatcher
{
    public function __construct(
        private NotificationRepository $notifications,
        private CommandBus $commandBus,
        private ?string $supervisorEmail,
        private ?string $supervisorPhone,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'ops.health_alert') {
            return;
        }

        $payload = $message->payload();

        $check = is_string($payload['check'] ?? null) ? $payload['check'] : '';
        if ($check === '') {
            return;
        }

        $detectedAt = is_string($payload['detected_at'] ?? null) ? $payload['detected_at'] : '';
        $anchor = 'ops-health:'.$check.':'.substr($detectedAt, 0, 10);

        if ($this->shouldNotify($anchor)) {
            $this->commandBus->dispatch(new QueueNotification(
                $anchor,
                MessageType::SupervisorIncident->value,
                $this->supervisorEmail,
                $this->supervisorPhone,
            ));
        }
    }

    /**
     * Fail-open: true si corresponde avisar (no existe ya el aviso del día). Ante un error leyendo el estado
     * de de-duplicación devuelve false —un problema de infraestructura NO se asume como incidente—.
     */
    private function shouldNotify(string $anchor): bool
    {
        try {
            return !$this->notifications->existsForShipmentAndType($anchor, MessageType::SupervisorIncident);
        } catch (Throwable) {
            return false;
        }
    }
}
