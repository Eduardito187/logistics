<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\ReceiveShipment;

use Logistics\Shared\Application\Command\Command;

/**
 * Comando de ingreso de un pedido, ya normalizado a primitivos (la fuente concreta —SAP, Magento,
 * tienda, Excel— ya se tradujo a este DTO). Es la API ÚNICA de entrada de pedidos del contexto.
 *
 * Idempotente por (source, externalId): reingresar el mismo pedido no crea un envío nuevo.
 */
final readonly class ReceiveShipment implements Command
{
    /**
     * @param list<ShipmentLineInput> $lines
     */
    public function __construct(
        public string $source,
        public string $externalId,
        public string $customerName,
        public string $addressText,
        public ?string $addressReference = null,
        public ?float $lat = null,
        public ?float $lng = null,
        public array $lines = [],
        // Datos de contacto del cliente: opcionales (las fuentes mínimas no siempre los traen).
        public ?string $customerDocumentId = null,
        public ?string $customerPhone = null,
        public ?string $customerEmail = null,
        // Nodo destino del envío (UUID de un nodo de red): opcional; lo pobla el ingest/SAP cuando lo
        // conoce. Mientras sea null, el listado por tienda no mostrará el envío (seguro por defecto).
        public ?string $destinationNodeId = null,
        // Dimensión de propiedad/fulfillment (ADR 017): por defecto 'owned' (retail, Dismac dueño), así
        // toda llamada existente sigue igual. Para marketplace: 'fbd'/'dropship' + el seller en ownerPartyId.
        public string $fulfillmentMode = 'owned',
        public ?string $ownerPartyId = null,
        public ?string $sellerSkuRef = null,
        // Referencia de la ORDEN original (multishipping): agrupa los envíos hermanos de una orden que
        // va a varios destinos. Si es null, cae al external_id (flujo de un solo destino, sin cambios).
        public ?string $orderReference = null,
        // Código del nodo de retiro / destino (network_nodes.code) cuando la fuente manda el código de la
        // tienda en vez del UUID. Solo se usa si no hay `destinationNodeId` ni sufijo "#n:{uuid}".
        public ?string $destinationNodeCode = null,
        // Nodo de ORIGEN informado por la fuente (de dónde sale el pedido: lo manda SAP o un traspaso), por
        // UUID o por código (`network_nodes.code`). Opcionales: sin ninguno, el origen se deriva (centro de
        // distribución de la ciudad destino). Si viene, el nodo debe existir; si vienen los dos, deben ser
        // el mismo nodo. Solo lo exponen las puertas de integración.
        public ?string $originNodeId = null,
        public ?string $originNodeCode = null,
        // Id estable del cliente (corporativo/B2B): viaja al envío para la restricción de vehículo dedicado.
        public ?string $customerId = null,
        // OLA 4: cuenta B2B (commerce/accounts) que originó el pedido; null = B2C. De ella se HEREDA la
        // modalidad de transporte por defecto si no viene explícita (ver handler).
        public ?string $businessAccountId = null,
        // OLA 4.2: modalidad de transporte EXPLÍCITA del pedido (own_fleet | third_party |
        // customer_pickup_own_vehicle). Null = se hereda de la cuenta B2B, o cae a own_fleet (B2C/sin cuenta).
        public ?string $transportMode = null,
        // OLA 4: COBRO CONTRA ENTREGA (COD). Monto en CENTAVOS (null = el pedido NO es contra-entrega; no hay
        // fuente en el pedido, es explícito) y su moneda (null → 'BOB' en el dominio).
        public ?int $codAmountCents = null,
        public ?string $codCurrency = null,
        // OLA 4: NIVEL DE SERVICIO explícito (standard | express | same_day). Null = estándar. Y el SLA en
        // minutos objetivo (null = se deriva del nivel aguas abajo).
        public ?string $serviceLevel = null,
        public ?int $slaMinutes = null,
    ) {}
}
