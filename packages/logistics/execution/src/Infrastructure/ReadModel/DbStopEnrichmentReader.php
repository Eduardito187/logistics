<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Logistics\Execution\Application\Contract\StopEnrichmentReader;

/**
 * Enriquecedor de paradas por lectura directa de las tablas de shipments.
 *
 * Resuelve EN LOTE (whereIn) para evitar N+1: una consulta a `shipments` (teléfono + referencia de
 * dirección) y otra a `shipment_lines` (líneas con miniatura). No usa los modelos Eloquent de shipments:
 * lee las columnas con el query builder, de modo que Ejecución no se acopla al dominio del otro contexto.
 * El teléfono y la referencia de dirección son tolerantes a datos ausentes (null). El producto de cada
 * línea, en cambio, SIEMPRE sale legible (nombre + SKU, con fallback a SKU y a "Producto"): nunca null
 * ni vacío, porque es lo que el chofer lee en la pantalla de entrega.
 */
final readonly class DbStopEnrichmentReader implements StopEnrichmentReader
{
    /** network_nodes.type → tipo de destino expuesto (store|warehouse); igual que en dispatch-lines. */
    /** Fuente de un traspaso interno entre nodos (shipments.source); no es un pedido de cliente. */
    private const string INTERNAL_TRANSFER_SOURCE = 'TRANSFER';

    private const array NODE_TYPE_MAP = [
        'distribution_center' => 'warehouse',
        'central_warehouse' => 'warehouse',
        'regional_warehouse' => 'warehouse',
        'store' => 'store',
        'pickup_point' => 'store',
        'agency' => 'store',
    ];

    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function forShipmentIds(array $shipmentIds): array
    {
        $ids = array_values(array_unique(array_filter($shipmentIds, static fn (string $id): bool => trim($id) !== '')));
        if ($ids === []) {
            return [];
        }

        $headers = $this->connection->table('shipments')
            ->whereIn('id', $ids)
            ->get(['id', 'customer_phone', 'address_reference', 'customer_name', 'destination_node_id', 'source', 'lat', 'lng', 'cod_amount_cents', 'cod_currency']);

        $lines = $this->connection->table('shipment_lines')
            ->whereIn('shipment_id', $ids)
            ->orderBy('created_at')
            ->get(['shipment_id', 'sku', 'product_name', 'quantity', 'product_image_url']);

        $itemsByShipment = $this->fillCatalogImages($this->groupItemsByShipment($lines));
        // Bultos de cada envío: misma fuente que las vistas de la entrega (units_total / unit_ids).
        $unitIdsByShipment = (new DbShipmentUnitIdsReader($this->connection))->forShipmentIds($ids);
        $nodesById = $this->nodesByIdFor($headers);

        $result = [];
        foreach ($headers as $header) {
            $shipmentId = (string) $header->id;
            $result[$shipmentId] = [
                'customer_phone' => $header->customer_phone !== null ? (string) $header->customer_phone : null,
                'address_reference' => $header->address_reference !== null ? (string) $header->address_reference : null,
                'items' => $itemsByShipment[$shipmentId] ?? [],
                'unit_ids' => $unitIdsByShipment[$shipmentId] ?? [],
                'units_total' => count($unitIdsByShipment[$shipmentId] ?? []),
                'destination' => $this->resolveDestination($header, $nodesById),
                // Coordenadas del destino del envío: respaldo de la parada cuando la suya quedó vacía.
                'lat' => is_numeric($header->lat ?? null) ? (float) $header->lat : null,
                'lng' => is_numeric($header->lng ?? null) ? (float) $header->lng : null,
                // Cobro contra entrega (COD) adeudado por el envío: monto en centavos y moneda, para que el POD
                // de la app autocomplete el cobro. Null = sin COD (la fuente de verdad vive en shipments).
                'cod_amount_cents' => is_numeric($header->cod_amount_cents ?? null) ? (int) $header->cod_amount_cents : null,
                'cod_currency' => $header->cod_currency !== null && trim((string) $header->cod_currency) !== '' ? strtoupper(trim((string) $header->cod_currency)) : null,
            ];
        }

        return $result;
    }

    /**
     * Carga EN LOTE los nodos destino referenciados por las cabeceras (evita N+1).
     *
     * @param  Collection<int, \stdClass>                                               $headers
     * @return array<string, array{name: string|null, type: string, code: string|null}>
     */
    private function nodesByIdFor(Collection $headers): array
    {
        $nodeIds = [];
        foreach ($headers as $header) {
            if ($header->destination_node_id !== null && trim((string) $header->destination_node_id) !== '') {
                $nodeIds[] = (string) $header->destination_node_id;
            }
        }
        $nodeIds = array_values(array_unique($nodeIds));
        if ($nodeIds === []) {
            return [];
        }

        $nodes = [];
        foreach ($this->connection->table('network_nodes')->whereIn('id', $nodeIds)->get(['id', 'name', 'type', 'code']) as $node) {
            $nodes[(string) $node->id] = [
                'name' => $node->name !== null ? (string) $node->name : null,
                'type' => self::NODE_TYPE_MAP[(string) $node->type] ?? 'store',
                'code' => $node->code !== null ? (string) $node->code : null,
            ];
        }

        return $nodes;
    }

    /**
     * Tipo de destino de la parada: domicilio (sin nodo) o nodo (store|warehouse) con su nombre y código.
     * Es lo que la app usa para elegir la acción: "Entregar" (POD) vs "Descargar" (escaneo de descarga).
     *
     * @param  array<string, array{name: string|null, type: string, code: string|null}>                                    $nodesById
     * @return array{type: string, name: string|null, node_code: string|null, node_id: string|null, delivery_mode: string}
     */
    private function resolveDestination(\stdClass $header, array $nodesById): array
    {
        $nodeId = $header->destination_node_id !== null ? trim((string) $header->destination_node_id) : '';
        if ($nodeId !== '' && isset($nodesById[$nodeId])) {
            $node = $nodesById[$nodeId];

            // Modalidad derivada, con la misma regla que el listado de envíos: un traspaso interno a un nodo
            // es `transfer`; un pedido de cliente a una tienda/punto de retiro es `store_pickup`.
            $internal = strtoupper(trim((string) ($header->source ?? ''))) === self::INTERNAL_TRANSFER_SOURCE;
            $mode = 'home_delivery';
            if ($internal) {
                $mode = 'transfer';
            } elseif ($node['type'] === 'store') {
                $mode = 'store_pickup';
            }

            return [
                'type' => $node['type'],
                'name' => $node['name'],
                'node_code' => $node['code'],
                'node_id' => $nodeId,
                'delivery_mode' => $mode,
            ];
        }

        // Sin nodo destino: entrega a domicilio. El nombre, si lo hay, es el del cliente.
        return [
            'type' => 'home',
            'name' => $header->customer_name !== null && trim((string) $header->customer_name) !== '' ? (string) $header->customer_name : null,
            'node_code' => null,
            'node_id' => null,
            'delivery_mode' => 'home_delivery',
        ];
    }

    /**
     * Agrupa las líneas por envío, con el producto SIEMPRE legible (ver mapLine), listo para pantalla.
     *
     * @param  Collection<int, \stdClass>                                                                   $lines
     * @return array<string, list<array{sku: string, name: string, quantity: int, image_url: string|null}>>
     */
    private function groupItemsByShipment(Collection $lines): array
    {
        $itemsByShipment = [];
        foreach ($lines as $line) {
            $shipmentId = (string) $line->shipment_id;
            $itemsByShipment[$shipmentId][] = $this->mapLine($line);
        }

        return $itemsByShipment;
    }

    /**
     * Rellena la imagen de producto FALTANTE con el fallback del catálogo (commerce/catalog) por SKU. Una
     * línea cuya `product_image_url` quedó null (típico de envíos ingresados por SAP, que no mandan imagen en
     * la línea) toma la imagen primaria del producto del catálogo. Lectura cross-context en lote y tolerante:
     * si el catálogo no está montado, la imagen sigue en null. Solo lee; nunca toca el write-path.
     *
     * @param  array<string, list<array{sku: string, name: string, quantity: int, image_url: string|null}>> $itemsByShipment
     * @return array<string, list<array{sku: string, name: string, quantity: int, image_url: string|null}>>
     */
    private function fillCatalogImages(array $itemsByShipment): array
    {
        $missingSkus = [];
        foreach ($itemsByShipment as $items) {
            foreach ($items as $item) {
                if ($item['image_url'] === null && $item['sku'] !== '') {
                    $missingSkus[] = $item['sku'];
                }
            }
        }
        if ($missingSkus === []) {
            return $itemsByShipment;
        }

        $catalogImages = (new CatalogProductImageReader($this->connection))->imagesBySku($missingSkus);
        if ($catalogImages === []) {
            return $itemsByShipment;
        }

        foreach ($itemsByShipment as $shipmentId => $items) {
            foreach ($items as $index => $item) {
                if ($item['image_url'] === null && isset($catalogImages[$item['sku']])) {
                    // Reconstruir el item completo (no mutar el offset anidado) para preservar la forma tipada.
                    $itemsByShipment[$shipmentId][$index] = [
                        'sku' => $item['sku'],
                        'name' => $item['name'],
                        'quantity' => $item['quantity'],
                        'image_url' => $catalogImages[$item['sku']],
                    ];
                }
            }
        }

        return $itemsByShipment;
    }

    /**
     * Mapea una línea a su forma de pantalla. Producto siempre legible: nombre + SKU. El SKU nunca es
     * null (cae a ""); si falta el nombre se usa el SKU y, si faltan ambos, "Producto". Nunca null/vacío.
     *
     * @return array{sku: string, name: string, quantity: int, image_url: string|null}
     */
    private function mapLine(\stdClass $line): array
    {
        $sku = $line->sku !== null ? trim((string) $line->sku) : '';
        $name = $line->product_name !== null ? trim((string) $line->product_name) : '';
        if ($name === '') {
            $name = $sku !== '' ? $sku : 'Producto';
        }

        return [
            'sku' => $sku,
            'name' => $name,
            'quantity' => (int) $line->quantity,
            'image_url' => $line->product_image_url !== null ? (string) $line->product_image_url : null,
        ];
    }
}
