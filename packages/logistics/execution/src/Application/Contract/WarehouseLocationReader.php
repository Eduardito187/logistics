<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Contract;

/**
 * Puerto de lectura del WMS (contexto warehouse): «¿de qué ubicación recoger este SKU?». La implementación
 * consulta warehouse por el QueryBus compartido (GetLocationsForSku), sin dependencia composer entre
 * contextos. Tolerante: un SKU sin ubicación o un fallo del WMS degradan a lista vacía (el picking sigue,
 * solo que sin ubicación sugerida ni descuento de inventario).
 *
 * Al extraer ejecución a un servicio aparte, la implementación pasa a llamar a la API de warehouse; esta
 * puerta de Application no cambia.
 */
interface WarehouseLocationReader
{
    /**
     * Ubicaciones donde está un SKU, acotadas al nodo si se indica, con stock primero.
     *
     * @return list<array{location_id: string, node_id: string, code: string, sku: string, quantity: int}>
     */
    public function locationsForSku(string $sku, ?string $nodeId = null): array;
}
