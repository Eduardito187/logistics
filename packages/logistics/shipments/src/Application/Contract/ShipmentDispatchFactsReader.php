<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Contract;

use Logistics\Shipments\Application\ReadModel\ShipmentDispatchFactView;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentDispatchFactsReader;

/**
 * Lado de LECTURA (CQRS) de los hechos de despacho de un envío que necesita otra puerta (ejecución): los
 * envíos de un pedido (uno por destino) y el nodo destino de un envío (alcance por tienda del POD).
 *
 * Vive en la Application de `shipments` porque es su esquema el que se lee: así ningún otro contexto toca
 * `shipments` directo. La implementación SQL es {@see DbShipmentDispatchFactsReader}.
 */
interface ShipmentDispatchFactsReader
{
    /**
     * Envíos del pedido (uno por destino) por su `order_reference`, ordenados por id (orden estable).
     *
     * @return list<ShipmentDispatchFactView>
     */
    public function factsForOrder(string $orderReference): array;

    /** Nodo destino del envío, o null si el envío no existe o no tiene nodo destino. */
    public function destinationNodeOf(string $shipmentId): ?string;
}
