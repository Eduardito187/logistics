<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Contract;

use Logistics\Network\Application\ReadModel\NetworkGraphView;

/**
 * Lado de LECTURA (CQRS) del grafo de la red (NET-001). La implementación vive en Infrastructure y lee por
 * query builder: nodos (`network_nodes`), tramos (`network_legs`) y, como enriquecimiento de solo lectura,
 * el volumen/estado de los tramos de envío (`shipment_legs`) para derivar grosor y semáforo SLA.
 *
 * Es TOLERANTE: ante cualquier fallo o tabla ausente devuelve el grafo con las métricas que pueda (o un
 * grafo vacío), nunca una excepción, para que el visor del admin y el embed público jamás reciban un error.
 */
interface NetworkGraphReader
{
    public function graph(): NetworkGraphView;
}
