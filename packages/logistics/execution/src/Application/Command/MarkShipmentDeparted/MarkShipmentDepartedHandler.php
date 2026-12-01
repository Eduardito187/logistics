<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\MarkShipmentDeparted;

use DateTimeImmutable;
use Logistics\Execution\Application\Contract\OrderLabelsGate;
use Logistics\Execution\Domain\Contract\DeliveryRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Registra la SALIDA del camión con un envío (inicio de ruta). Idempotente: el agregado no reemite si la
 * entrega ya salió o está resuelta. Si no hay entrega abierta para el envío, no hace nada (tolerante: la
 * ruta puede incluir envíos sin entrega abierta todavía).
 *
 * Guarda de etiquetas: al salir se verifica que el pedido tenga etiquetas emitidas. El AVISO al supervisor
 * lo emite el reactor del outbox sobre `execution.shipment_departed` (siempre). El BLOQUEO duro (rechazar la
 * salida) solo ocurre si está configurado (`$blockWithoutLabels`, apagado por default): hay que ser flexibles
 * y no trabar una entrega por este motivo salvo que el dueño lo endurezca.
 *
 * @implements CommandHandler<MarkShipmentDeparted>
 */
final class MarkShipmentDepartedHandler implements CommandHandler
{
    public function __construct(
        private readonly DeliveryRepository $deliveries,
        private readonly RecordDomainEvents $recordEvents,
        private readonly OrderLabelsGate $labelsGate,
        private readonly bool $blockWithoutLabels,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof MarkShipmentDeparted) {
            throw ExecutionException::because('MarkShipmentDepartedHandler solo maneja MarkShipmentDeparted');
        }

        $delivery = $this->deliveries->findByShipmentId($command->shipmentId);
        if ($delivery === null) {
            return;
        }

        // Bloqueo OPCIONAL (default apagado): solo si el dueño lo endurece, se rechaza la salida sin etiqueta.
        // Sin esto (el caso normal), la salida procede y el aviso lo manda el reactor de shipment_departed.
        if ($this->blockWithoutLabels && !$this->labelsGate->hasLabelsForShipment($command->shipmentId)) {
            throw ExecutionException::because(
                "el envío {$command->shipmentId} no tiene etiquetas emitidas y el bloqueo de despacho está activo "
                .'(LABELS_BLOCK_WITHOUT_LABELS): emitir etiquetas antes de la salida o apagar el bloqueo',
            );
        }

        $delivery->markDeparted(new DateTimeImmutable($command->occurredAt));

        $this->deliveries->save($delivery);

        $this->recordEvents->record($delivery->releaseEvents(), 'execution.delivery');
    }
}
