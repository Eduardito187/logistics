<?php

declare(strict_types=1);

namespace Logistics\Shipments\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Modalidad de TRANSPORTE del pedido/envío (OLA 4.2, R8/D3): quién mueve la carga hasta el cliente.
 *
 * La "empresa" que recibe es un cliente B2B más (D3); lo que cambia es cómo se transporta. Los tres modos
 * coinciden con `business_terms.default_transport_mode` de la cuenta (commerce/accounts), para que el
 * default de una cuenta B2B se herede al pedido (ver ReceiveShipmentHandler) y se pueda sobreescribir.
 *
 * Por defecto `own_fleet`: así todo pedido existente, y el B2C sin cuenta, sigue operando con flota propia.
 */
enum TransportMode: string
{
    use CaseInsensitiveEnum;

    /** Lo lleva la FLOTA PROPIA de Dismac (última milla con chofer). Es el modo por defecto. */
    case OwnFleet = 'own_fleet';

    /** Lo lleva una transportadora TERCERIZADA (OLA 2). */
    case ThirdParty = 'third_party';

    /**
     * El CLIENTE retira con SU PROPIO CAMIÓN: el envío se cierra al cargar en el vehículo del cliente,
     * con prueba (foto/firma) DEL CLIENTE, no del chofer (ver Shipment::closeByCustomerPickup).
     */
    case CustomerPickupOwnVehicle = 'customer_pickup_own_vehicle';

    /** Modo por defecto cuando la fuente no lo informa (y el B2C sin cuenta). */
    public static function default(): self
    {
        return self::OwnFleet;
    }

    /** ¿Es el caso «el cliente manda su camión»? Habilita el cierre por carga en el vehículo del cliente. */
    public function isCustomerPickupOwnVehicle(): bool
    {
        return $this === self::CustomerPickupOwnVehicle;
    }
}
