<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\RecordCustomerPickup;

use Logistics\Shared\Application\Command\Command;

/**
 * Comando de CIERRE por «el cliente manda su camión» (OLA 4.2): el cliente cargó la mercadería en su propio
 * vehículo y deja su prueba (foto/firma). Solo aplica a envíos en modo customer_pickup_own_vehicle.
 */
final readonly class RecordCustomerPickup implements Command
{
    public function __construct(
        public string $shipmentId,
        // Tipo de prueba del cliente: 'photo' | 'signature'.
        public string $proofKind,
        // URL o path de la foto/firma ya subida al storage. Null en el cierre offline (la foto aún no subió):
        // en ese caso `hasPhoto` es true y el binario llega después por la cola de fotos del envío.
        public ?string $proofReference,
        // Quién, del lado del cliente, retiró y firmó (nombre / documento). Sale del actor o del cuerpo.
        public string $capturedBy,
        // Momento del retiro (ISO 8601). Null = ahora.
        public ?string $occurredAt = null,
        // Offline-first (igual que el POD): se cerró con una foto que todavía no subió. Vale como prueba
        // cumplida cuando no viene `proofReference`; la foto se liga async por POST /app/deliveries/photos.
        public bool $hasPhoto = false,
    ) {}
}
