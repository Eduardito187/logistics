<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Contract;

/**
 * Convierte un (origen, destino, modo de acarreo) en la SECUENCIA DE TRAMOS (legs) que lo materializa.
 * Es el insumo que la ola de planning mapea a los tramos del envío (ShipmentLeg del package shipments).
 *
 * network NO decide el modo de acarreo (eso lo decide planning) ni elige el camión: solo arma la
 * secuencia de tramos según el modelo Dismac:
 *
 *  - PROPIA, mismo departamento → 1 tramo: origen → destino (nodo o cliente), own_fleet.
 *  - PROPIA, interdepartamental → 2 tramos: origen → hub del departamento destino (own_fleet), y luego
 *    hub destino → destino final (own_fleet).
 *  - TERCERIZADO → 2 tramos: origen → almacén de la transportadora (own_fleet, nuestro handoff corto) y
 *    luego almacén transportadora → destino final (third_party, con carrier_id).
 *
 * El acarreo (`haulage_mode`) de CADA tramo es 'own_fleet' o 'third_party' (no el modo a nivel envío):
 * así lo consume shipments sin traducción.
 *
 * @phpstan-type ItineraryLegRow array{seq: int, from_node_id: string, to_node_id: string|null, from_department: string|null, to_department: string|null, haulage_mode: string, carrier_id: string|null}
 */
interface ItineraryPlanner
{
    /**
     * Arma la secuencia de tramos de un envío. El último tramo termina en `to_node_id = $destinationNodeId`
     * cuando el destino es un nodo de la red (tienda, punto de recojo), o en `to_node_id = null` cuando es una
     * entrega a domicilio (cliente por geolocalización, `$customerGeo`). `$haulageMode` es la decisión de
     * planning ('own_fleet' | 'outsourced'); `$carrierId`/`$carrierHubNodeId` solo aplican a tercerizado (si el
     * hub es null se resuelve por el directorio de la red).
     *
     * `$deliveryMode` es la MODALIDAD de entrega como string estable ('home_delivery' | 'store_pickup' |
     * 'transfer'; '' = desconocida). network NO depende del enum de shipments: solo interpreta el string, y
     * únicamente 'home_delivery' dispara el tramo final tienda → cliente cuando la ruta acaba en una tienda.
     * Default '' (desconocida): degrada seguro, sin tramo final (comportamiento previo a la OLA VII).
     *
     * @param  array{lat: float, lng: float}|null $customerGeo  coordenadas del cliente (entrega a domicilio)
     * @param  string                             $deliveryMode modalidad de entrega (string estable)
     * @return list<ItineraryLegRow>
     */
    public function planLegs(
        string $originNodeId,
        ?string $destinationNodeId,
        string $destinationDepartment,
        ?array $customerGeo,
        string $haulageMode,
        ?string $carrierId,
        ?string $carrierHubNodeId,
        string $deliveryMode = '',
    ): array;
}
