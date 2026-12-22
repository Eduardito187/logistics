<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Dispatch;

use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\DriftObservationRepository;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\Service\DriftClassifier;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Throwable;

/**
 * Reacción de NOTIFICACIONES ante una divergencia de stock físico↔lógico (inventory.stock_drift_detected)
 * que llega por el outbox (B4). Sustituye a StockDriftAlertDispatcher sumando dos cosas:
 *
 * 1. OBSERVABILIDAD: registra SIEMPRE el drift en un read model (por nodo y día) para el panel, con su
 *    clasificación accionable/informativa. El registro es fail-open: si falla, no corta el drenado ni la
 *    alerta (la observabilidad nunca degrada la operación).
 * 2. ALERTA SOLO ACCIONABLE: avisa al supervisor únicamente cuando el drift supera los umbrales
 *    (DriftClassifier), para no generar ruido con divergencias despreciables. De-duplica por (nodo, día)
 *    con una clave sintética como ancla de la notificación, y es fail-open ante error de lectura del
 *    estado de de-dup (un problema de infraestructura no se asume como incidente).
 *
 * No ajusta stock (eso es decisión humana): solo observa y, si corresponde, escala la alerta. Nunca rompe
 * el drenado del outbox.
 */
final readonly class ActionableDriftAlertDispatcher implements MessageDispatcher
{
    public function __construct(
        private NotificationRepository $notifications,
        private DriftObservationRepository $observations,
        private DriftClassifier $classifier,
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
        if ($nodeId === '') {
            return;
        }

        $discrepancies = is_numeric($payload['discrepancies'] ?? null) ? (int) $payload['discrepancies'] : 0;
        $checkedSkus = is_numeric($payload['checked_skus'] ?? null) ? (int) $payload['checked_skus'] : 0;
        $detectedAt = is_string($payload['detected_at'] ?? null) ? $payload['detected_at'] : '';

        $actionable = $this->classifier->isActionable($discrepancies, $checkedSkus);
        $ratio = $this->classifier->ratio($discrepancies, $checkedSkus);

        // Observabilidad: registra el drift para el panel (fail-open, no corta la alerta ni el outbox).
        $this->recordObservation($nodeId, $discrepancies, $checkedSkus, $ratio, $actionable, $detectedAt);

        // Alerta SOLO si es accionable y todavía no se avisó hoy por este nodo.
        if (!$actionable) {
            return;
        }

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
     * Registra la observación de drift. Fail-open: cualquier error de persistencia se traga (la
     * observabilidad nunca debe cortar el drenado del outbox ni impedir la alerta).
     */
    private function recordObservation(
        string $nodeId,
        int $discrepancies,
        int $checkedSkus,
        float $ratio,
        bool $actionable,
        string $detectedAt,
    ): void {
        try {
            $this->observations->record($nodeId, $discrepancies, $checkedSkus, $ratio, $actionable, $detectedAt);
        } catch (Throwable) {
            // Observabilidad best-effort: se ignora el fallo.
        }
    }

    /**
     * Fail-open: true si corresponde avisar (no existe ya el aviso del día). Ante un error leyendo el
     * estado de de-duplicación devuelve false (un problema de infraestructura no se asume como incidente).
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
