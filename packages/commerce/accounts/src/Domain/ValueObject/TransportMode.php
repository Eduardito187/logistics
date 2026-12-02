<?php

declare(strict_types=1);

namespace Commerce\Accounts\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Modalidad de transporte por defecto de un cliente B2B (roadmap R4/R8/D3, OLA 4.2). AQUÍ solo se guarda
 * la PREFERENCIA de la cuenta; el flujo (cierre al cargar, prueba del cliente, etc.) lo implementa OLA 4.2
 * en `shipments`. Un pedido puede sobrescribirla, pero este es el valor por defecto heredado de la cuenta.
 *
 * - OwnFleet: nosotros mandamos el camión (flota propia).
 * - ThirdParty: tercerizamos a una transportadora (OLA 2).
 * - CustomerPickupOwnVehicle: el cliente retira con su propio camión (el pedido se cierra al cargar en su
 *   vehículo, con prueba del cliente, no del chofer).
 */
enum TransportMode: string
{
    use CaseInsensitiveEnum;

    case OwnFleet = 'own_fleet';
    case ThirdParty = 'third_party';
    case CustomerPickupOwnVehicle = 'customer_pickup_own_vehicle';
}
