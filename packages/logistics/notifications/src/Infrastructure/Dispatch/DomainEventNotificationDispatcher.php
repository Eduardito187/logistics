<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Dispatch;

use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Wiring por eventos de dominio (P1-NOT): cuando el relay del outbox procesa un hecho de otro contexto
 * (Envíos, Ejecución, Tracking), este dispatcher traduce el evento al tipo de mensaje al cliente que le
 * corresponde y encola la notificación con el comando QueueNotification.
 *
 * Es idempotente: antes de encolar comprueba que no exista ya una notificación de ese envío y tipo, así
 * la reentrega at-least-once del outbox no duplica avisos. La propia QueueNotification graba sus eventos
 * al outbox (RecordDomainEvents), así que el envío real sigue siendo asíncrono y transaccional.
 *
 * Solo atiende los eventos del mapa; cualquier otro lo ignora, para componerse con los dispatchers de
 * otros contextos sin pisarlos. El integrador enruta los prefijos `shipments.`, `execution.` y
 * `tracking.` a este dispatcher en la config del outbox (ver README del package).
 *
 * TRASPASO interno: no tiene cliente, así que para ese envío no se encola NINGÚN aviso (ver
 * SkipsInternalTransfers). Cuesta una lectura del envío por hecho, y solo cuando el hecho está en el mapa y
 * todavía no se avisó; si la lectura falla se comporta como siempre.
 */
final readonly class DomainEventNotificationDispatcher implements MessageDispatcher
{
    use SkipsInternalTransfers;

    /**
     * Mapa evento de dominio → tipo de mensaje al cliente. Un evento sin entrada no genera notificación.
     *
     * @var array<string, MessageType>
     */
    private const EVENT_MAP = [
        'shipments.shipment_received' => MessageType::OrderReceived,
        'execution.shipment_prepared' => MessageType::InPreparation,
        'execution.node_reception_recorded' => MessageType::AtDistributionCenter,
        'execution.shipment_loaded' => MessageType::Loaded,
        'execution.shipment_delivered' => MessageType::Delivered,
        'execution.delivery_failed' => MessageType::Failed,
        'shipments.shipment_rescheduled' => MessageType::Rescheduled,
        'execution.route_stop_skipped' => MessageType::DeliverySkipped,
        'tracking.status_changed' => MessageType::EnRoute,
        // Tercerización (OLA 2 — 2.2): el viaje del transportista llegó a la ciudad de destino. Es un
        // hecho a NIVEL VIAJE con varios envíos (shipment_ids[]): se encola un aviso por cada envío.
        'carriers.carrier_trip_arrived' => MessageType::ArrivedAtCityCoordination,
        // El transportista entregó un envío de su viaje: reusa el hito de entrega ya existente.
        'carriers.carrier_shipment_delivered' => MessageType::Delivered,
        // El cliente retiró con su propio vehículo (OLA 4.2, modalidad customer_pickup_own_vehicle): el
        // envío se cierra como entregado y se avisa con el mismo hito de entrega.
        'shipments.shipment_picked_up_by_customer' => MessageType::Delivered,
    ];

    public function __construct(
        private NotificationRepository $notifications,
        private CommandBus $commandBus,
        private ?QueryBus $queryBus = null,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        $messageType = self::EVENT_MAP[$message->eventName()] ?? null;
        if ($messageType === null) {
            return;
        }

        $payload = $message->payload();

        // Soporta el hecho a nivel envío (`shipment_id`) y el hecho a nivel viaje con varios envíos
        // (`shipment_ids[]`, p. ej. `carriers.carrier_trip_arrived`): se encola un aviso por cada envío.
        foreach ($this->shipmentIds($payload) as $shipmentId) {
            $this->queueForShipment($shipmentId, $messageType, $payload);
        }
    }

    /**
     * Encola la notificación de un envío, salvo que ya exista (idempotencia ante reentregas del outbox)
     * o sea un traspaso interno (sin cliente a quien avisar).
     *
     * @param array<string, mixed> $payload
     */
    private function queueForShipment(string $shipmentId, MessageType $messageType, array $payload): void
    {
        // Idempotencia: no re-encolar el mismo hito del mismo envío ante reentregas del outbox.
        if ($this->notifications->existsForShipmentAndType($shipmentId, $messageType)) {
            return;
        }

        // Un traspaso interno no tiene cliente a quien avisarle.
        if ($this->isInternalTransfer($this->queryBus, $shipmentId)) {
            return;
        }

        $email = isset($payload['customer_email']) && is_string($payload['customer_email']) ? $payload['customer_email'] : null;
        $phone = isset($payload['customer_phone']) && is_string($payload['customer_phone']) ? $payload['customer_phone'] : null;
        $telegramChatId = isset($payload['telegram_chat_id']) && is_string($payload['telegram_chat_id']) ? $payload['telegram_chat_id'] : null;
        // Clave del cliente para aplicar sus preferencias de canal (I4). Si el hecho no la trae, queda
        // null y la cascada se resuelve sin podar (transparente).
        $customerKey = isset($payload['customer_id']) && is_string($payload['customer_id']) && $payload['customer_id'] !== ''
            ? $payload['customer_id']
            : null;

        $this->commandBus->dispatch(new QueueNotification(
            $shipmentId,
            $messageType->value,
            $email,
            $phone,
            $telegramChatId,
            $customerKey,
        ));
    }

    /**
     * Lista de envíos del hecho, sin duplicados y en orden. Toma `shipment_id` (envío único) y cada id
     * válido de `shipment_ids[]` (nivel viaje). Ignora valores vacíos o no-string.
     *
     * @param  array<string, mixed> $payload
     * @return list<string>
     */
    private function shipmentIds(array $payload): array
    {
        $candidates = [];

        $single = $payload['shipment_id'] ?? null;
        if (is_string($single)) {
            $candidates[] = $single;
        }

        $many = $payload['shipment_ids'] ?? null;
        if (is_array($many)) {
            foreach ($many as $id) {
                if (is_string($id)) {
                    $candidates[] = $id;
                }
            }
        }

        $ids = [];
        foreach ($candidates as $id) {
            if ($id !== '' && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
