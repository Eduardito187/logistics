<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Hechos mínimos de un envío que necesita la puerta de ejecución para asignarlo a un camión (atar a la ruta
 * y abrir la entrega): id del envío, nombre del cliente y dirección (para la parada) y estado actual.
 *
 * Es el lado de LECTURA primitivo de `shipments` que consume el contexto de ejecución, para no acoplar su
 * Presentation al esquema de este contexto (meta «extraíble a microservicio»).
 */
final readonly class ShipmentDispatchFactView
{
    public function __construct(
        public string $shipmentId,
        public ?string $customerName,
        public ?string $addressText,
        public string $status,
    ) {}
}
