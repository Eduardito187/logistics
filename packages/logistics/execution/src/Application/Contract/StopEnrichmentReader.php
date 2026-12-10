<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Contract;

/**
 * Puerta de lectura para ENRIQUECER las paradas de la ruta del chofer con datos del envío que NO viven en
 * Ejecución (teléfono del cliente, referencia de dirección y líneas del pedido viven en shipments).
 *
 * El contrato es de solo lectura y en primitivos: no expone agregados ni modelos de otro contexto, así la
 * Aplicación de Ejecución no se acopla al dominio de shipments. La implementación (Infrastructure) resuelve
 * los datos por lectura directa de las tablas, EN LOTE, para evitar una consulta por parada.
 *
 * @phpstan-type StopItem array{sku: string, name: string, quantity: int, image_url: string|null}
 * @phpstan-type StopDestination array{type: string, name: string|null, node_code: string|null, node_id?: string|null, delivery_mode?: string}
 * @phpstan-type StopEnrichment array{customer_phone: string|null, address_reference: string|null, items: list<StopItem>, unit_ids: list<string>, units_total?: int, destination?: StopDestination, lat?: float|null, lng?: float|null, cod_amount_cents?: int|null, cod_currency?: string|null}
 */
interface StopEnrichmentReader
{
    /**
     * Resuelve, para un lote de envíos, el teléfono del cliente, la referencia de dirección, las líneas y
     * el TIPO DE DESTINO de la parada (cliente/domicilio vs hub/tienda/almacén), para que la app muestre la
     * acción correcta: "Entregar" (POD) a domicilio, "Descargar" (escaneo) en un nodo.
     *
     * @param  list<string>                  $shipmentIds ids de envío de las paradas de la ruta
     * @return array<string, StopEnrichment> mapa id de envío => datos; los envíos no encontrados no aparecen
     */
    public function forShipmentIds(array $shipmentIds): array;
}
