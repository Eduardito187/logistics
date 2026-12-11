<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Support;

use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Resuelve NOMBRES legibles para la capa Filament de Aduanas (NUNCA UUID a la vista): nodos de la red
 * (depósito transitorio / almacén destino), proveedores del exterior, órdenes de compra de importación y
 * productos del catálogo por SKU.
 *
 * Lectura cross-context en SOLO lectura por el query builder (sin acoplar el Eloquent de otros contextos:
 * cada contexto se mantiene autónomo y extraíble a microservicio). Los mapas se cachean en Valkey con TTL
 * corto para evitar el N+1 al pintar tablas, formularios e infolists (I-053); nunca se memoiza en estática
 * (fuga bajo Octane). Degrada a vacío/etiqueta neutra si la tabla todavía no existe.
 */
final class CustomsReadNames
{
    /** Vida del caché de los mapas (segundos); estos maestros casi no cambian, 60s de staleness es aceptable. */
    private const CACHE_TTL_SECONDS = 60;

    /**
     * Nombre legible de un nodo de la red (nombre + código), o el propio id si ya no resuelve.
     */
    public static function nodeLabel(?string $nodeId): string
    {
        $nodeId = trim((string) $nodeId);
        if ($nodeId === '') {
            return __('Unknown node');
        }

        return self::nodeMap()[$nodeId] ?? $nodeId;
    }

    /**
     * Mapa id→"nombre (código)" de todos los nodos de la red, para `Select::options()` del almacén destino.
     *
     * @return array<string, string>
     */
    public static function nodeMap(): array
    {
        return Cache::remember('admin:customs:node-names', self::CACHE_TTL_SECONDS, static function (): array {
            if (!DbSchema::hasTable('network_nodes')) {
                return [];
            }

            $map = [];
            foreach (DB::table('network_nodes')->orderBy('name')->get(['id', 'name', 'code']) as $row) {
                $map[(string) $row->id] = (string) $row->name.' ('.(string) $row->code.')';
            }

            return $map;
        });
    }

    /**
     * Mapa id→"nombre (código)" de los nodos de DEPÓSITO TRANSITORIO (NodeType bonded_warehouse); si la
     * columna de tipo no existe todavía, cae a todos los nodos para no dejar el select vacío.
     *
     * @return array<string, string>
     */
    public static function bondedNodeMap(): array
    {
        return Cache::remember('admin:customs:bonded-node-names', self::CACHE_TTL_SECONDS, static function (): array {
            if (!DbSchema::hasTable('network_nodes')) {
                return [];
            }

            $query = DB::table('network_nodes')->orderBy('name');
            if (DbSchema::hasColumn('network_nodes', 'type')) {
                $query->where('type', 'bonded_warehouse');
            }

            $map = [];
            foreach ($query->get(['id', 'name', 'code']) as $row) {
                $map[(string) $row->id] = (string) $row->name.' ('.(string) $row->code.')';
            }

            return $map;
        });
    }

    /**
     * Nombre legal de un proveedor del exterior por su id, o una etiqueta neutra si ya no resuelve.
     */
    public static function supplierLabel(?string $supplierId): string
    {
        $supplierId = trim((string) $supplierId);
        if ($supplierId === '') {
            return __('No supplier');
        }

        return self::supplierMap()[$supplierId] ?? $supplierId;
    }

    /**
     * Mapa id→"nombre (NIT)" de proveedores, para resolver etiquetas; se mantiene en caché corto.
     *
     * @return array<string, string>
     */
    public static function supplierMap(): array
    {
        return Cache::remember('admin:customs:supplier-names', self::CACHE_TTL_SECONDS, static function (): array {
            if (!DbSchema::hasTable('procurement_suppliers')) {
                return [];
            }

            $map = [];
            foreach (DB::table('procurement_suppliers')->orderBy('legal_name')->get(['id', 'legal_name', 'tax_id']) as $row) {
                $map[(string) $row->id] = (string) $row->legal_name.' ('.(string) $row->tax_id.')';
            }

            return $map;
        });
    }

    /**
     * Resultados de búsqueda server-side de proveedores (para `Select::getSearchResultsUsing`): coincide por
     * nombre legal o NIT, acotado. Devuelve id→"nombre (NIT)". Degrada a vacío si la tabla no existe.
     *
     * @return array<string, string>
     */
    public static function supplierSearch(string $term): array
    {
        $term = trim($term);
        if ($term === '' || !DbSchema::hasTable('procurement_suppliers')) {
            return [];
        }

        $rows = DB::table('procurement_suppliers')
            ->where(static function ($query) use ($term): void {
                $query->where('legal_name', 'ilike', '%'.$term.'%')
                    ->orWhere('tax_id', 'ilike', '%'.$term.'%');
            })
            ->orderBy('legal_name')
            ->limit(50)
            ->get(['id', 'legal_name', 'tax_id']);

        $options = [];
        foreach ($rows as $row) {
            $options[(string) $row->id] = (string) $row->legal_name.' ('.(string) $row->tax_id.')';
        }

        return $options;
    }

    /**
     * Resultados de búsqueda server-side de órdenes de compra de IMPORTACIÓN (para el select del nº de OC):
     * coincide por número correlativo (PO-####). La clave es el `number` humano (lo que persiste el comando),
     * NUNCA el UUID. Acota a `is_import = true` si la columna existe. Degrada a vacío si la tabla no existe.
     *
     * @return array<string, string>
     */
    public static function importPurchaseOrderSearch(string $term): array
    {
        $term = trim($term);
        if (!DbSchema::hasTable('procurement_purchase_orders')) {
            return [];
        }

        $query = DB::table('procurement_purchase_orders')->orderByDesc('number')->limit(50);
        if (DbSchema::hasColumn('procurement_purchase_orders', 'is_import')) {
            $query->where('is_import', true);
        }
        if ($term !== '') {
            $query->where('number', 'ilike', '%'.$term.'%');
        }

        $options = [];
        foreach ($query->get(['number']) as $row) {
            $number = (string) $row->number;
            $options[$number] = $number;
        }

        return $options;
    }

    /**
     * Etiqueta legible de un producto: "Nombre · SKU". Enriquece por el catálogo (QueryBus) y cachea el
     * resultado por SKU (TTL corto) para evitar el N+1 en infolists con muchas líneas (I-053). Si no
     * resuelve, cae al SKU. NUNCA muestra "bulto" ni vacío.
     */
    public static function productLabel(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return __('Product');
        }

        return Cache::remember('admin:customs:product-label:'.$sku, self::CACHE_TTL_SECONDS, static function () use ($sku): string {
            if (!class_exists(GetProductBySku::class)) {
                return $sku;
            }

            try {
                $view = app(QueryBus::class)->ask(new GetProductBySku($sku));
                if (is_object($view) && method_exists($view, 'toArray')) {
                    $data = $view->toArray();
                    $name = is_array($data) && isset($data['name']) ? (string) $data['name'] : '';
                    if ($name !== '') {
                        return $name.' · '.$sku;
                    }
                }
            } catch (\Throwable) {
                // Catálogo no disponible o SKU inexistente: se cae al SKU.
            }

            return $sku;
        });
    }
}
