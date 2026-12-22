<?php

declare(strict_types=1);

namespace Logistics\Shipments\Domain\ValueObject;

use DateTimeImmutable;
use Logistics\Shipments\Domain\Exception\ShipmentsException;

/**
 * Prueba de que el CLIENTE cargó la mercadería en su propio vehículo (modo customer_pickup_own_vehicle).
 *
 * Reencuadra el modelo de evidencia de la entrega (foto/firma) al cierre por «cliente manda su camión»: la
 * prueba la deja el cliente que retira (capturedBy), no el chofer. `reference` es la URL o el path de la
 * foto/firma ya subida (mismo criterio que la evidencia de ejecución: el binario vive en el storage).
 */
final readonly class CustomerPickupEvidence
{
    private function __construct(
        public CustomerPickupProofKind $kind,
        public string $reference,
        public string $capturedBy,
        public DateTimeImmutable $occurredAt,
    ) {}

    /**
     * Arma la evidencia validando que haya referencia (foto/firma) y que conste QUIÉN del lado del cliente
     * la dejó: sin eso no es prueba del cliente. `occurredAt` por defecto es ahora.
     */
    public static function of(
        CustomerPickupProofKind $kind,
        string $reference,
        string $capturedBy,
        ?DateTimeImmutable $occurredAt = null,
    ): self {
        $reference = trim($reference);
        if ($reference === '') {
            throw ShipmentsException::because('la prueba del retiro del cliente necesita una foto o firma (reference vacío)');
        }

        return new self($kind, $reference, self::requireCapturedBy($capturedBy), $occurredAt ?? new DateTimeImmutable);
    }

    /**
     * Prueba de retiro con FOTO PENDIENTE (offline-first, igual que el POD asíncrono): se registra el cierre
     * sin la referencia porque la foto todavía no subió; el binario llega después por la cola de fotos del
     * envío (POST /app/deliveries/photos con shipment_id) y se liga por su cuenta. `reference` queda vacío a
     * propósito (lo marca {@see isPhotoPending()}); siempre es de tipo foto.
     */
    public static function photoPending(
        string $capturedBy,
        ?DateTimeImmutable $occurredAt = null,
    ): self {
        return new self(
            CustomerPickupProofKind::Photo,
            '',
            self::requireCapturedBy($capturedBy),
            $occurredAt ?? new DateTimeImmutable,
        );
    }

    /**
     * ¿La foto de la prueba todavía no llegó? (cierre offline: la referencia está vacía y llega async).
     */
    public function isPhotoPending(): bool
    {
        return $this->reference === '';
    }

    private static function requireCapturedBy(string $capturedBy): string
    {
        $capturedBy = trim($capturedBy);
        if ($capturedBy === '') {
            throw ShipmentsException::because('la prueba del retiro necesita constar quién del cliente la dejó (captured_by vacío)');
        }

        return $capturedBy;
    }

    /**
     * @return array{kind: string, reference: string, captured_by: string, occurred_at: string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'reference' => $this->reference,
            'captured_by' => $this->capturedBy,
            'occurred_at' => $this->occurredAt->format(DATE_ATOM),
        ];
    }
}
