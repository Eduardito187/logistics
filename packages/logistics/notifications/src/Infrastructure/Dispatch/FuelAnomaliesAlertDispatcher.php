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
 * Reacción de NOTIFICACIONES ante las anomalías de combustible detectadas por el barrido programado de
 * fleetops (fleetops.fuel_anomalies_detected) que llega por el outbox: avisa al SUPERVISOR de operaciones
 * (aviso interno SupervisorIncident) para que revise los vehículos con rendimiento atípico, cargas sobre la
 * capacidad del tanque, odómetros inconsistentes o recargas sospechosas. No corrige nada —eso es decisión
 * humana—; solo escala la alerta.
 *
 * Idempotente: de-duplica por día (clave sintética `fuel-anomalies:<as_of>`), de modo que la reentrega
 * at-least-once del outbox —y varias corridas del barrido el mismo día— no repiten el aviso. Fail-open: ante
 * un error leyendo el estado de notificaciones NO avisa (no se asume incidente por un problema de
 * infraestructura). Tolerante: nunca rompe el drenado del outbox.
 */
final readonly class FuelAnomaliesAlertDispatcher implements MessageDispatcher
{
    public function __construct(
        private NotificationRepository $notifications,
        private CommandBus $commandBus,
        private ?string $supervisorEmail,
        private ?string $supervisorPhone,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'fleetops.fuel_anomalies_detected') {
            return;
        }

        $payload = $message->payload();

        $total = is_numeric($payload['total'] ?? null) ? (int) $payload['total'] : 0;
        if ($total <= 0) {
            return;
        }

        $asOf = is_string($payload['as_of'] ?? null) ? $payload['as_of'] : '';
        $anchor = 'fuel-anomalies:'.substr($asOf, 0, 10);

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
