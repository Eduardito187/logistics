<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Query\GetNetworkGraph;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el grafo completo de la red (nodos + aristas con volumen y SLA). Sin filtros: la red tiene pocos
 * nodos y el grafo entero cabe holgado en una sola lectura cacheable.
 */
final readonly class GetNetworkGraph implements Query {}
