<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Support;

use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Resuelve NOMBRES legibles para la capa Filament de reabastecimiento (NUNCA UUID a la vista): nodos de la
 * red (origen/destino/consolidación/recojo), vehículos de la flota propia y productos del catálogo por SKU.
 *
 * Evita el N+1 que provocaba resolver la etiqueta de cada celda con una query por fila (I-053, P0-2): los
 * maestros (nodos, vehículos) se cargan UNA vez en un mapa id→etiqueta cacheado en Valkey con TTL corto, y
 * cada fila resuelve con una búsqueda en memoria sobre ese mapa (equivalente a un WHERE IN por página, pero
 * compartido entre páginas). La etiqueta de producto se cachea por SKU (igual que Aduanas). Nunca se memoiza
 * en estática (fuga bajo Octane). Degrada a id/etiqueta neutra si la tabla todavía no existe o no resuelve.
 */
final class ReplenishmentReadNames
{
    /** Vida del caché de los mapas (segundos); estos maestros casi no cambian, 60s de staleness es aceptable. */
    private const CACHE_TTL_SECONDS = 60;

    /**
     * Mapa id→"nombre (código)" de todos los nodos de la red; una sola query, cacheada.
     *
     * @return array<string, string>
     */
    public static function nodeMap(): array
    {
        return Cache::remember('admin:replenishment:node-names', self::CACHE_TTL_SECONDS, static function (): array {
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
     * Etiqueta legible de un nodo por su id (nombre + código); si no resuelve, cae al propio id.
     */
    public static function nodeLabel(?string $nodeId): string
    {
        $nodeId = trim((string) $nodeId);
        if ($nodeId === '') {
            return '';
        }

        return self::nodeMap()[$nodeId] ?? $nodeId;
    }

    /**
     * Mapa id→placa de todos los vehículos de la flota propia; una sola query, cacheada.
     *
     * @return array<string, string>
     */
    public static function vehicleMap(): array
    {
        return Cache::remember('admin:replenishment:vehicle-plates', self::CACHE_TTL_SECONDS, static function (): array {
            if (!DbSchema::hasTable('fleet_vehicles')) {
                return [];
            }

            $map = [];
            foreach (DB::table('fleet_vehicles')->orderBy('plate')->get(['id', 'plate']) as $row) {
                $map[(string) $row->id] = (string) $row->plate;
            }

            return $map;
        });
    }

    /**
     * Etiqueta legible de un vehículo por su id (placa); si es nulo/vacío cae a un guion, si no resuelve al id.
     */
    public static function vehicleLabel(?string $vehicleId): string
    {
        $vehicleId = trim((string) $vehicleId);
        if ($vehicleId === '') {
            return '—';
        }

        return self::vehicleMap()[$vehicleId] ?? $vehicleId;
    }

    /**
     * Etiqueta legible de un producto: "Nombre · SKU". Enriquece por el catálogo (QueryBus) y cachea el
     * resultado por SKU (TTL corto) para evitar el N+1 en infolists con muchas líneas (I-053, P1-12). Si no
     * resuelve, cae al SKU. NUNCA muestra "bulto" ni vacío.
     */
    public static function productLabel(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return __('Product');
        }

        return Cache::remember('admin:replenishment:product-label:'.$sku, self::CACHE_TTL_SECONDS, static function () use ($sku): string {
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

    /**
     * Busca productos del catálogo para un Select buscable (B3): devuelve mapa `sku → "Nombre (SKU)"`,
     * acotado, filtrando por nombre o SKU. Consulta on-demand (no carga el catálogo entero en memoria) para
     * escalar a millones de SKU. El VALOR del select es el SKU (nunca un UUID).
     *
     * @return array<string, string>
     */
    public static function searchProducts(string $term): array
    {
        $term = trim($term);
        if (!DbSchema::hasTable('commerce_products')) {
            return [];
        }

        $query = DB::table('commerce_products');
        if ($term !== '') {
            $query->where(static function ($q) use ($term): void {
                $q->where('name', 'ilike', '%'.$term.'%')
                    ->orWhere('canonical_sku', 'ilike', '%'.$term.'%');
            });
        }

        $options = [];
        foreach ($query->orderBy('name')->limit(50)->get(['name', 'canonical_sku']) as $row) {
            $sku = (string) $row->canonical_sku;
            $options[$sku] = (string) $row->name.' ('.$sku.')';
        }

        return $options;
    }

    /**
     * Etiqueta "Nombre (SKU)" de un producto por su SKU, para el valor ya elegido de un Select (B3). Cae al
     * propio SKU si el catálogo no resuelve. NUNCA muestra "bulto" ni vacío.
     */
    public static function productOptionLabel(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return __('Product');
        }

        return Cache::remember('admin:replenishment:product-option:'.$sku, self::CACHE_TTL_SECONDS, static function () use ($sku): string {
            if (!DbSchema::hasTable('commerce_products')) {
                return $sku;
            }

            $name = DB::table('commerce_products')->where('canonical_sku', $sku)->value('name');

            return is_string($name) && $name !== '' ? $name.' ('.$sku.')' : $sku;
        });
    }
}
