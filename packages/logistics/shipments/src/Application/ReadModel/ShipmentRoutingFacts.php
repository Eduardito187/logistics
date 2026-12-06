<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Datos del envío que necesita la construcción del itinerario (BuildShipmentItinerary): sus extremos
 * (nodo/departamento de origen y de destino), la coordenada del cliente para la entrega a domicilio y la
 * MODALIDAD de entrega ya derivada (señal explícita de domicilio / recojo / traspaso).
 *
 * Solo primitivos: lo arma el lado de lectura directo desde la fila del envío, sin reconstituir el agregado.
 */
final readonly class ShipmentRoutingFacts
{
    /**
     * @param ?string $deliveryMode modalidad de entrega DERIVADA como string estable (valor de DeliveryMode:
     *                              'home_delivery' | 'store_pickup' | 'transfer'); null = sin derivar
     */
    public function __construct(
        public string $shipmentId,
        public ?string $originNodeId,
        public ?string $destinationNodeId,
        public ?string $originDepartment,
        public ?string $destinationDepartment,
        public ?float $lat,
        public ?float $lng,
        public ?string $deliveryMode = null,
    ) {}

    /**
     * Coordenada del cliente en el shape que espera el router, o null si el envío no tiene lat/lng.
     *
     * @return array{lat: float, lng: float}|null
     */
    public function customerGeo(): ?array
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }

        return ['lat' => $this->lat, 'lng' => $this->lng];
    }
}
