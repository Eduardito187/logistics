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
 * Reacción de NOTIFICACIONES ante el cierre de una corrida de reposición (replenishment.reorder_run_completed)
 * que llega por el outbox: si la corrida sugirió reponer algo (suggested_count > 0), avisa al encargado de
 * compras / SUPERVISOR (aviso interno SupervisorIncident) para que revise las sugerencias. Si no sugirió
 * nada, no avisa (anti-ruido).
 *
 * Idempotente: de-duplica por (nodo, fecha de corrida) con una clave sintética como ancla de la
 * notificación (el nodo puede venir vacío → 'all' para una corrida global), de modo que la reentrega
 * at-least-once del outbox no repite el aviso. Fail-open: ante un error leyendo el estado de notificaciones
 * NO avisa. Tolerante: nunca rompe el drenado del outbox.
 */
final readonly class ReorderRunCompletedAlertDispatcher implements MessageDispatcher
{
    public function __construct(
        private NotificationRepository $notifications,
        private CommandBus $commandBus,
        private ?string $supervisorEmail,
        private ?string $supervisorPhone,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'replenishment.reorder_run_completed') {
            return;
        }

        $payload = $message->payload();

        $suggested = is_numeric($payload['suggested_count'] ?? null) ? (int) $payload['suggested_count'] : 0;
        if ($suggested <= 0) {
            return;
        }

        $nodeId = is_string($payload['node_id'] ?? null) && $payload['node_id'] !== '' ? $payload['node_id'] : 'all';
        $runDate = is_string($payload['run_date'] ?? null) ? $payload['run_date'] : '';
        $anchor = 'reorder-run:'.$nodeId.':'.$runDate;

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
