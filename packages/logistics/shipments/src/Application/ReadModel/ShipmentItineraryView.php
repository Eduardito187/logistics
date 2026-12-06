<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Itinerario multi-tramo de un envío para la EXPOSICIÓN: el id del envío y sus tramos ya enriquecidos
 * (nombres legibles + punto de control), en orden de recorrido (`seq`). Listo para serializar a JSON tanto
 * en el endpoint app como en la ficha del admin.
 */
final readonly class ShipmentItineraryView
{
    /**
     * @param list<ShipmentItineraryLegView> $legs
     */
    public function __construct(
        public string $shipmentId,
        public array $legs,
    ) {}

    /**
     * @return array{shipment_id: string, legs: list<array{seq: int, haulage_mode: string, status: string, from_node_name: string|null, to_node_name: string|null, from_department: string|null, to_department: string|null, carrier_name: string|null, control_point: string, control_point_label: string, departed_at: string|null, arrived_at: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'shipment_id' => $this->shipmentId,
            'legs' => array_map(static fn (ShipmentItineraryLegView $leg): array => $leg->toArray(), $this->legs),
        ];
    }
}
