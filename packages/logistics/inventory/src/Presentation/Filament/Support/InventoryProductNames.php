<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Resolvedor de NOMBRE DE PRODUCTO por SKU, propio del contexto inventory (no se importa el de warehouse:
 * cada contexto es autónomo). Lee el catálogo de commerce (`commerce_products.canonical_sku → name`) y,
 * como respaldo, el nombre con que llegó en las líneas de envío (`shipment_lines.sku → product_name`).
 *
 * Regla dura de etiquetado: SIEMPRE «Nombre (SKU)»; si no hay nombre legible, el SKU solo. NUNCA "bulto",
 * ni vacío, ni un UUID.
 *
 * Lectura cross-context read-only (sin dep composer), tolerante a tabla ausente (degrada a SKU solo). El
 * mapa id→nombre se cachea con TTL corto en vez de memoizarse en estática: bajo Octane el worker vive entre
 * requests y una estática serviría nombres viejos y crecería en memoria; el caché se refresca solo.
 */
final class InventoryProductNames
{
    /** Vida del caché del mapa de nombres (segundos). Staleness ≤60s, aceptable para nombres. */
    private const TTL = 60;

    /** Clave de caché del mapa sku→nombre. */
    private const CACHE_KEY = 'admin:inventory-product-names';

    /**
     * Etiqueta legible de un SKU: «Nombre (SKU)» si hay nombre, o el SKU solo si no. Nunca vacío.
     */
    public static function label(string $sku): string
    {
        $name = self::map()[$sku] ?? null;

        if ($name === null || $name === '') {
            return $sku;
        }

        return $name.' ('.$sku.')';
    }

    /**
     * Mapa sku→nombre, resuelto en lote y cacheado con TTL corto.
     *
     * @return array<string, string>
     */
    public static function map(): array
    {
        /** @var array<string, string> $map */
        $map = Cache::remember(self::CACHE_KEY, self::TTL, static fn (): array => self::load());

        return $map;
    }

    /**
     * Carga el mapa sku→nombre. Primero el respaldo (líneas de envío) y luego el catálogo de commerce, que
     * pisa al respaldo por ser la fuente autoritativa del nombre del producto.
     *
     * @return array<string, string>
     */
    private static function load(): array
    {
        $map = [];

        // Respaldo: el nombre con que llegó el producto en las líneas de envío. DISTINCT para no traer una
        // fila por línea repetida del mismo SKU.
        try {
            foreach (DB::table('shipment_lines')->distinct()->get(['sku', 'product_name']) as $row) {
                $sku = (string) $row->sku;
                $name = (string) $row->product_name;
                if ($sku !== '' && $name !== '') {
                    $map[$sku] = $name;
                }
            }
        } catch (Throwable) {
            // Tabla ausente en este entorno: seguimos sin respaldo.
        }

        // Catálogo de commerce (autoritativo): pisa el respaldo.
        try {
            foreach (DB::table('commerce_products')->get(['canonical_sku', 'name']) as $row) {
                $sku = (string) $row->canonical_sku;
                $name = (string) $row->name;
                if ($sku !== '' && $name !== '') {
                    $map[$sku] = $name;
                }
            }
        } catch (Throwable) {
            // Tabla ausente en este entorno: nos quedamos con lo que haya.
        }

        return $map;
    }
}
