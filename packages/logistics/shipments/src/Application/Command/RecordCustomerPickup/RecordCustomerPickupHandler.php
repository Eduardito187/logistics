<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\RecordCustomerPickup;

use DateTimeImmutable;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Domain\ValueObject\CustomerPickupEvidence;
use Logistics\Shipments\Domain\ValueObject\CustomerPickupProofKind;
use Logistics\Shipments\Domain\ValueObject\ShipmentId;
use Throwable;

/**
 * Cierra el envío por retiro del cliente con su propio camión (modo customer_pickup_own_vehicle): arma la
 * evidencia (foto/firma del cliente), delega en el agregado y publica el hecho al outbox.
 *
 * Carga el envío con bloqueo de fila (FOR UPDATE): el cierre es un cambio de estado, y así no se pisa con
 * otros hechos concurrentes sobre el mismo envío.
 *
 * @implements CommandHandler<RecordCustomerPickup>
 */
final class RecordCustomerPickupHandler implements CommandHandler
{
    public function __construct(
        private readonly ShipmentRepository $shipments,
        private readonly RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof RecordCustomerPickup) {
            throw ShipmentsException::because('RecordCustomerPickupHandler solo maneja RecordCustomerPickup');
        }

        $shipment = $this->shipments->findByIdForUpdate(ShipmentId::fromString($command->shipmentId));
        if ($shipment === null) {
            throw ShipmentsException::because("no existe el envío {$command->shipmentId}");
        }

        $kind = CustomerPickupProofKind::tryFromLoose($command->proofKind);
        if ($kind === null) {
            throw ShipmentsException::because("tipo de prueba de retiro inválido: {$command->proofKind}");
        }

        $reference = $command->proofReference !== null ? trim($command->proofReference) : '';
        $occurredAt = $this->occurredAtOf($command->occurredAt);

        // Cierre offline (igual que el POD asíncrono): sin referencia aún, pero con `hasPhoto` y tipo foto, se
        // acepta la prueba como pendiente; el binario llega después por la cola de fotos del envío. En cualquier
        // otro caso se exige la referencia (el VO lanza si viene vacía).
        $evidence = $reference === '' && $command->hasPhoto && $kind === CustomerPickupProofKind::Photo
            ? CustomerPickupEvidence::photoPending($command->capturedBy, $occurredAt)
            : CustomerPickupEvidence::of($kind, $reference, $command->capturedBy, $occurredAt);

        $shipment->closeByCustomerPickup($evidence);

        $this->shipments->save($shipment);
        $this->recordEvents->record($shipment->releaseEvents(), 'shipments.shipment');
    }

    /**
     * Interpreta el momento del retiro: ISO 8601 válido, o ahora si no vino o no es interpretable.
     */
    private function occurredAtOf(?string $raw): ?DateTimeImmutable
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable(trim($raw));
        } catch (Throwable) {
            return null;
        }
    }
}
