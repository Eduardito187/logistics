<?php

declare(strict_types=1);

namespace Logistics\Network\Application\ReadModel;

/**
 * Modelo de lectura de un HUB DE TRANSFERENCIA (almacén de handoff) válido para la entrega a la
 * transportadora de un envío. Forma plana y primitiva, lista para serializar a la API de la app.
 *
 * `carrierId` / `carrierName` son anulables a propósito: hoy la red NO modela un vínculo nodo→transportadora
 * (un `carrier_hub` no pertenece a una transportadora concreta en el esquema), así que normalmente viajan en
 * null. Quedan en el contrato para cuando ese vínculo exista (p. ej. un `network_nodes.carrier_id` o el mapa
 * de tercerización por departamento), sin romper el shape ya publicado.
 *
 * `city` se deriva del DEPARTAMENTO del nodo (nombre legible, p. ej. «Santa Cruz»): la red ubica cada nodo
 * en su departamento, que es la unidad geográfica que maneja (la jerarquía fina vive en coverage). Null si
 * el nodo no tiene departamento reconocible.
 */
final readonly class CarrierHandoffHubView
{
    public function __construct(
        public string $nodeId,
        public string $name,
        public string $nodeCode,
        public ?string $city = null,
        public ?string $carrierId = null,
        public ?string $carrierName = null,
    ) {}

    /**
     * @return array{node_id: string, name: string, node_code: string, city: string|null, carrier_id: string|null, carrier_name: string|null}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'name' => $this->name,
            'node_code' => $this->nodeCode,
            'city' => $this->city,
            'carrier_id' => $this->carrierId,
            'carrier_name' => $this->carrierName,
        ];
    }
}
