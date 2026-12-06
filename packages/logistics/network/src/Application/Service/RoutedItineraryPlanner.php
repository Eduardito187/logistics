<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Service;

use Logistics\Network\Application\Contract\ItineraryPlanner;
use Logistics\Network\Application\Contract\NetworkNodeDirectory;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Network\Domain\ValueObject\HaulageMode;
use Logistics\Network\Domain\ValueObject\NodeType;

/**
 * Ruteo por defecto: aplica el modelo Dismac de tramos sobre el directorio de nodos de la red.
 *
 * Determinista dado el directorio: resuelve departamentos y hubs con el lector y arma la secuencia con
 * reglas puras. Tolerante a datos faltantes (ver cada rama): si no puede resolver un hub intermedio,
 * degrada a un tramo directo en vez de romper, para no bloquear a planning.
 */
final readonly class RoutedItineraryPlanner implements ItineraryPlanner
{
    /**
     * Valor de modalidad (contrato de string estable, independiente de shipments) que dispara el tramo final
     * tienda → cliente: SOLO la entrega a domicilio lo lleva. Coincide con el literal de la modalidad de
     * entrega de shipments ('home_delivery'), pero network no depende de ese enum: solo del string.
     */
    private const string HOME_DELIVERY_MODE = 'home_delivery';

    public function __construct(
        private NetworkNodeDirectory $directory,
    ) {}

    public function planLegs(
        string $originNodeId,
        ?string $destinationNodeId,
        string $destinationDepartment,
        ?array $customerGeo,
        string $haulageMode,
        ?string $carrierId,
        ?string $carrierHubNodeId,
        string $deliveryMode = '',
    ): array {
        $originDepartment = $this->directory->departmentOf($originNodeId);
        $destinationDepartmentCode = Department::tryFromText($destinationDepartment)?->value;

        // Entrega a domicilio: el último tramo termina en el cliente (to_node_id null); entrega a un nodo
        // de la red: termina en ese nodo. El cliente por geo (customerGeo) implica destinationNodeId null.
        $finalNodeId = $destinationNodeId;

        $mode = HaulageMode::tryFromLoose($haulageMode);

        if ($mode === HaulageMode::Outsourced) {
            return $this->outsourcedLegs(
                $originNodeId,
                $finalNodeId,
                $originDepartment,
                $destinationDepartmentCode,
                $carrierId,
                $carrierHubNodeId,
            );
        }

        // Flota propia (own_fleet por defecto si el modo no se reconoce).
        return $this->ownFleetLegs(
            $originNodeId,
            $finalNodeId,
            $originDepartment,
            $destinationDepartmentCode,
            $deliveryMode,
        );
    }

    /**
     * Flota propia. Mismo departamento (o departamento indeterminable): un solo tramo directo.
     * Interdepartamental: dos tramos, el primero hasta el hub del departamento destino. Si la ruta termina
     * en una tienda y el envío es a domicilio, se añade un tramo final tienda → cliente (ver más abajo).
     *
     * @param  string                                                                                                                                                                        $deliveryMode modalidad de entrega (string estable); 'home_delivery' = reparto a domicilio
     * @return list<array{seq: int, from_node_id: string, to_node_id: string|null, from_department: string|null, to_department: string|null, haulage_mode: string, carrier_id: string|null}>
     */
    private function ownFleetLegs(
        string $originNodeId,
        ?string $finalNodeId,
        ?string $originDepartment,
        ?string $destinationDepartment,
        string $deliveryMode,
    ): array {
        $sameDepartment = $originDepartment !== null
            && $destinationDepartment !== null
            && $originDepartment === $destinationDepartment;

        // Mismo departamento, o no se puede determinar el destino: un tramo directo origen → destino.
        if ($sameDepartment || $destinationDepartment === null) {
            $legs = [
                $this->leg(1, $originNodeId, $finalNodeId, $originDepartment, $destinationDepartment, HaulageMode::LEG_OWN_FLEET, null),
            ];

            return $this->withStoreToClientLeg($legs, $finalNodeId, $destinationDepartment, $deliveryMode);
        }

        // Interdepartamental: primer tramo hasta el hub del departamento destino.
        $destinationHub = $this->directory->hubOfDepartment($destinationDepartment);

        // Sin hub sembrado en el departamento destino: degrada a un tramo directo (riesgo documentado).
        if ($destinationHub === null) {
            $legs = [
                $this->leg(1, $originNodeId, $finalNodeId, $originDepartment, $destinationDepartment, HaulageMode::LEG_OWN_FLEET, null),
            ];

            return $this->withStoreToClientLeg($legs, $finalNodeId, $destinationDepartment, $deliveryMode);
        }

        $legs = [
            $this->leg(1, $originNodeId, $destinationHub, $originDepartment, $destinationDepartment, HaulageMode::LEG_OWN_FLEET, null),
            $this->leg(2, $destinationHub, $finalNodeId, $destinationDepartment, $destinationDepartment, HaulageMode::LEG_OWN_FLEET, null),
        ];

        return $this->withStoreToClientLeg($legs, $finalNodeId, $destinationDepartment, $deliveryMode);
    }

    /**
     * Tramo FINAL tienda → cliente (puntos de control 2 y 3 del diagrama, OLA VII): cuando la ruta de flota
     * propia TERMINA en una TIENDA como nodo y el envío es a DOMICILIO, la sucursal hace la última milla y
     * se añade un tramo terminal `store → cliente` (to_node_id null, own_fleet, con el seq siguiente).
     *
     * El gatillo es la MODALIDAD de entrega EXPLÍCITA (`$deliveryMode === 'home_delivery'`), no la mera
     * presencia de geolocalización del cliente: un envío de RECOJO (store_pickup) puede traer lat/lng del
     * cliente y aun así terminar en la tienda (el cliente retira), y nunca debe recibir este tramo. La
     * geolocalización queda como dato del envío, no como señal de modalidad. Así:
     *  - Recojo en tienda (store_pickup): la ruta termina en la tienda → NO se añade (el cliente retira),
     *    aunque haya geo del cliente.
     *  - Traspaso interno (transfer): termina en el nodo → NO se añade (no hay cliente que reciba).
     *  - Entrega a domicilio que ya acaba en el cliente (finalNodeId null, p. ej. CD → cliente o tienda →
     *    cliente directo): el último tramo ya termina en el cliente → NO se añade.
     *  - Modalidad desconocida (''): degrada seguro → NO se añade.
     * Degrada con elegancia: si no se puede confirmar que el nodo final es una tienda, no añade nada.
     *
     * @param  list<array{seq: int, from_node_id: string, to_node_id: string|null, from_department: string|null, to_department: string|null, haulage_mode: string, carrier_id: string|null}> $legs
     * @param  string                                                                                                                                                                        $deliveryMode modalidad de entrega (string estable)
     * @return list<array{seq: int, from_node_id: string, to_node_id: string|null, from_department: string|null, to_department: string|null, haulage_mode: string, carrier_id: string|null}>
     */
    private function withStoreToClientLeg(
        array $legs,
        ?string $finalNodeId,
        ?string $destinationDepartment,
        string $deliveryMode,
    ): array {
        if ($deliveryMode !== self::HOME_DELIVERY_MODE || $finalNodeId === null) {
            return $legs;
        }

        if ($this->directory->typeOf($finalNodeId) !== NodeType::Store->value) {
            return $legs;
        }

        // El seq es correlativo 1..n, así que el siguiente es la cantidad de tramos + 1.
        $legs[] = $this->leg(count($legs) + 1, $finalNodeId, null, $destinationDepartment, $destinationDepartment, HaulageMode::LEG_OWN_FLEET, null);

        return $legs;
    }

    /**
     * Tercerizado: handoff corto de flota propia al almacén de la transportadora y luego tramo third_party
     * hasta el destino. Sin almacén de transportadora sembrado: degrada a un tramo único third_party
     * directo (riesgo documentado).
     *
     * @return list<array{seq: int, from_node_id: string, to_node_id: string|null, from_department: string|null, to_department: string|null, haulage_mode: string, carrier_id: string|null}>
     */
    private function outsourcedLegs(
        string $originNodeId,
        ?string $finalNodeId,
        ?string $originDepartment,
        ?string $destinationDepartment,
        ?string $carrierId,
        ?string $carrierHubNodeId,
    ): array {
        $carrierHub = $carrierHubNodeId ?? $this->directory->carrierHub($carrierId);

        // Sin almacén de transportadora: un solo tramo third_party directo origen → destino.
        if ($carrierHub === null) {
            return [
                $this->leg(1, $originNodeId, $finalNodeId, $originDepartment, $destinationDepartment, HaulageMode::LEG_THIRD_PARTY, $carrierId),
            ];
        }

        $carrierHubDepartment = $this->directory->departmentOf($carrierHub);

        return [
            // Handoff nuestro: flota propia hasta el almacén de la transportadora.
            $this->leg(1, $originNodeId, $carrierHub, $originDepartment, $carrierHubDepartment, HaulageMode::LEG_OWN_FLEET, null),
            // Tramo largo del tercero hasta el destino final.
            $this->leg(2, $carrierHub, $finalNodeId, $carrierHubDepartment, $destinationDepartment, HaulageMode::LEG_THIRD_PARTY, $carrierId),
        ];
    }

    /**
     * Arma un tramo en la forma primitiva del contrato.
     *
     * @return array{seq: int, from_node_id: string, to_node_id: string|null, from_department: string|null, to_department: string|null, haulage_mode: string, carrier_id: string|null}
     */
    private function leg(
        int $seq,
        string $fromNodeId,
        ?string $toNodeId,
        ?string $fromDepartment,
        ?string $toDepartment,
        string $haulageMode,
        ?string $carrierId,
    ): array {
        return [
            'seq' => $seq,
            'from_node_id' => $fromNodeId,
            'to_node_id' => $toNodeId,
            'from_department' => $fromDepartment,
            'to_department' => $toDepartment,
            'haulage_mode' => $haulageMode,
            'carrier_id' => $carrierId,
        ];
    }
}
