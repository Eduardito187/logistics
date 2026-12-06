<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Modelo de lectura ENRIQUECIDO de un tramo del envío para la EXPOSICIÓN (endpoint app + ficha admin): toma
 * el tramo crudo ({@see ShipmentLegView}) y le agrega los NOMBRES legibles ya resueltos (nunca UUID) y una
 * etiqueta de PUNTO DE CONTROL derivada del estado del tramo.
 *
 * Reglas de presentación (regla del dueño: nunca UUID a la vista):
 *  - `fromNodeName`/`toNodeName`: nombre del nodo si resuelve; si no, el departamento; para el extremo que
 *    llega al cliente final (sin nodo ni departamento) se usa "Customer address", NUNCA el UUID.
 *  - `carrierName`: nombre de la transportadora cuando el tramo es tercerizado; null si es flota propia.
 *  - `controlPoint`: código estable del punto de control (`not_started` / `in_transit` / `arrived` /
 *    `delivered`); `controlPointLabel`: su texto legible en inglés (el contrato de API es inglés; el admin
 *    traduce por es.json desde el código).
 */
final readonly class ShipmentItineraryLegView
{
    public function __construct(
        public int $seq,
        public string $haulageMode,
        public string $status,
        public ?string $fromNodeName,
        public ?string $toNodeName,
        public ?string $fromDepartment,
        public ?string $toDepartment,
        public ?string $carrierName,
        public string $controlPoint,
        public string $controlPointLabel,
        public ?string $departedAt,
        public ?string $arrivedAt,
    ) {}

    /**
     * @return array{seq: int, haulage_mode: string, status: string, from_node_name: string|null, to_node_name: string|null, from_department: string|null, to_department: string|null, carrier_name: string|null, control_point: string, control_point_label: string, departed_at: string|null, arrived_at: string|null}
     */
    public function toArray(): array
    {
        return [
            'seq' => $this->seq,
            'haulage_mode' => $this->haulageMode,
            'status' => $this->status,
            'from_node_name' => $this->fromNodeName,
            'to_node_name' => $this->toNodeName,
            'from_department' => $this->fromDepartment,
            'to_department' => $this->toDepartment,
            'carrier_name' => $this->carrierName,
            'control_point' => $this->controlPoint,
            'control_point_label' => $this->controlPointLabel,
            'departed_at' => $this->departedAt,
            'arrived_at' => $this->arrivedAt,
        ];
    }
}
