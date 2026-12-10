<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Query\ListCarrierHandoffHubs;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista los HUBS DE TRANSFERENCIA válidos para hacer el handoff (entrega a la transportadora) de un envío.
 *
 * La app Flutter la consume para mostrar un SELECT de almacenes de handoff en vez de que el chofer tipee o
 * escanee a mano el `carrier_hub_node_id`. La identidad del envío es su UUID; el handler resuelve el
 * departamento de origen del envío para ordenar los hubs por cercanía (ver el handler).
 */
final readonly class ListCarrierHandoffHubs implements Query
{
    public function __construct(
        public string $shipmentId,
    ) {}
}
