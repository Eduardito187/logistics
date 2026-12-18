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
 * Reacción de NOTIFICACIONES ante una divergencia de stock físico↔lógico detectada por el barrido
 * programado (inventory.stock_drift_detected) que llega por el outbox: avisa al SUPERVISOR de operaciones
 * (aviso interno SupervisorIncident) para que revise el nodo. No ajusta stock —eso es una decisión humana—;
 * solo escala la alerta.
 *
 * Idempotente: de-duplica por (nodo, día) con una clave sintética como ancla de la notificación, de modo
 * que la reentrega at-least-once del outbox —y varias corridas del barrido el mismo día— no repiten el
 * aviso. Fail-open: ante un error leyendo el estado de notificaciones NO avisa (no se asume incidente por
 * un problema de infraestructura). Tolerante: nunca rompe el drenado del outbox.
 */
final readonly class StockDriftAlertDispatcher implements MessageDispatcher
{
    public function __construct(
        private NotificationRepository $notifications,
        private CommandBus $commandBus,
        private ?string $supervisorEmail,
        private ?string $supervisorPhone,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'inventory.stock_drift_detected') {
            return;
        }

        $payload = $message->payload();

        $nodeId = is_string($payload['node_id'] ?? null) ? $payload['node_id'] : '';
        $discrepancies = is_numeric($payload['discrepancies'] ?? null) ? (int) $payload['discrepancies'] : 0;
        if ($nodeId === '' || $discrepancies <= 0) {
            return;
        }

        $detectedAt = is_string($payload['detected_at'] ?? null) ? $payload['detected_at'] : '';
        $anchor = 'stock-drift:'.$nodeId.':'.substr($detectedAt, 0, 10);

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
