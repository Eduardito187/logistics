<?php

declare(strict_types=1);

namespace Logistics\Network\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Tipo de nodo de la red logística.
 *
 * Más adelante pueden sumarse lockers u otros puntos; por ahora son los tipos declarados (ver README del package).
 */
enum NodeType: string
{
    use CaseInsensitiveEnum;

    /** Centro de distribución: origen y pulmón del stock. */
    case DistributionCenter = 'distribution_center';

    /** Tienda física: recibe, despacha y permite recojo. */
    case Store = 'store';

    /** Punto de recojo dedicado (sin venta en piso). */
    case PickupPoint = 'pickup_point';

    /**
     * Almacén central: recibe mercadería de proveedores (inbound/ASN), la etiqueta y la distribuye como
     * un CD. Habilita los andenes de recepción (ReceivingDock) del marketplace (ver roadmap §5). Aguas
     * abajo se comporta como un centro de distribución.
     */
    case CentralWarehouse = 'central_warehouse';

    /**
     * Almacén de una transportadora: el punto donde nuestra flota propia DEJA la carga para que un
     * tercero haga el tramo largo (modelo tercerizado). Es un hub de handoff: recibe nuestra mercadería
     * (inbound) y desde él continúa el tramo third_party. No ofrece corredor terminal por sí mismo.
     */
    case CarrierHub = 'carrier_hub';

    /**
     * Depósito transitorio aduanero (OLA III, F2 — régimen de importación, ley Bolivia): la mercadería
     * importada espera acá su nacionalización. Recibe la importación (inbound) pero su stock NO está
     * disponible hasta que se nacionaliza (eso lo gobierna el contexto `customs`, no la red).
     */
    case BondedWarehouse = 'bonded_warehouse';

    /**
     * Almacén regional (OLA VII, punto de control 4 del diagrama): nodo intermedio de un departamento que
     * RECIBE la carga del tramo interdepartamental y la RE-DESPACHA hacia su última milla. Aguas abajo se
     * comporta como un centro de distribución: concentra la distribución de su departamento y puede ofrecer
     * última milla al cliente. Habilita el relevo "almacén → regional → transporte → cliente".
     */
    case RegionalWarehouse = 'regional_warehouse';

    /**
     * Agencia de un tercero (OLA VII, punto de control 5 del diagrama): punto de una transportadora/agencia
     * donde nuestra carga hace handoff y desde el que el tercero continúa (y puede entregar al cliente).
     * Recibe nuestra mercadería (inbound) y funciona como nodo de handoff/terminal, análogo a un carrier_hub:
     * no ofrece por sí mismo un corredor de la red (la entrega al cliente se modela como tramo third_party).
     */
    case Agency = 'agency';

    /**
     * Etiqueta legible en inglés para el admin y la consola.
     */
    public function label(): string
    {
        return match ($this) {
            self::DistributionCenter => 'Distribution center',
            self::Store => 'Store',
            self::PickupPoint => 'Pickup point',
            self::CentralWarehouse => 'Central warehouse',
            self::CarrierHub => 'Carrier hub',
            self::BondedWarehouse => 'Bonded warehouse',
            self::RegionalWarehouse => 'Regional warehouse',
            self::Agency => 'Agency',
        };
    }

    /**
     * ¿El nodo recibe carga como un hub? El almacén central recibe de proveedores, el almacén de la
     * transportadora recibe nuestro handoff, el almacén regional recibe el tramo interdepartamental para
     * re-despacharlo y la agencia recibe nuestro handoff hacia el tercero; todos habilitan andenes de
     * recepción. El CD, la tienda y el punto de recojo no.
     */
    public function receivesInbound(): bool
    {
        return $this === self::CentralWarehouse
            || $this === self::CarrierHub
            || $this === self::BondedWarehouse
            || $this === self::RegionalWarehouse
            || $this === self::Agency;
    }
}
