<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Contract;

/**
 * Lado de LECTURA (CQRS) para listar los hubs de transferencia de un envío. La implementación vive en
 * Infrastructure y lee por query builder, sin hidratar agregados ni acoplarse por composer a otros
 * contextos (lee las tablas `shipments` y `network_nodes` como enriquecimiento de solo lectura).
 *
 * Todas las lecturas son TOLERANTES: `activeHandoffHubs()` devuelve lista vacía ante cualquier fallo, para
 * que la app nunca reciba un error al abrir el SELECT. `shipmentContext()` devuelve null SOLO cuando el
 * envío no existe (o su id no tiene forma de UUID), lo que el handler traduce a un 404 de dominio.
 */
interface CarrierHandoffHubReader
{
    /**
     * Contexto de alcance del envío. Null = el envío no existe (→ 404). Si existe, el código de departamento
     * de ORIGEN del envío (donde la flota propia deja la carga), o null si el envío todavía no lo tiene.
     *
     * @return array{origin_department: string|null}|null
     */
    public function shipmentContext(string $shipmentId): ?array;

    /**
     * Nodos de handoff ACTIVOS de la red: los tipos cuyo propósito documentado es recibir nuestra carga para
     * el tramo tercerizado (`carrier_hub` y `agency`), ordenados por código. Lista vacía si no hay ninguno.
     *
     * @return list<array{node_id: string, code: string, name: string, department: string|null}>
     */
    public function activeHandoffHubs(): array;
}
