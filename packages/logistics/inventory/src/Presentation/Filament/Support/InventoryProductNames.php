<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Support;

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Infrastructure\Cache\NameCache;
use Throwable;

/**
 * Resolvedor de NOMBRE DE PRODUCTO por SKU, propio del contexto inventory (no se importa el de warehouse:
 * cada contexto es autónomo). Lee el catálogo de commerce (`commerce_products.canonical_sku → name`) y,
 * como respaldo, el nombre con que llegó en las líneas de envío (`shipment_lines.sku → product_name`).
 *
 * Regla dura de etiquetado: SIEMPRE «Nombre (SKU)»; si no hay nombre legible, el SKU solo. NUNCA "bulto",
 * ni vacío, ni un UUID.
 *
 * Lectura cross-context read-only (sin dep composer), tolerante a tabla ausente (degrada a SKU solo).
 * Resuelve EN LOTE por página (`labels()` con WHERE IN del set visible), nunca con un full-scan de las
 * tablas. El nombre de cada SKU se cachea con TTL corto en vez de memoizarse en estática: bajo Octane el
 * worker vive entre requests y una estática serviría nombres viejos y crecería en memoria; el caché se
 * refresca solo.
 */
final class InventoryProductNames
{
    /** Prefijo de la clave de caché del nombre crudo de UN sku. */
    private const CACHE_PREFIX = 'admin:inventory-product-name:';

    /**
     * Etiqueta legible de un SKU: «Nombre (SKU)» si hay nombre, o el SKU solo si no. Nunca vacío.
     */
    public static function label(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return $sku;
        }

        return self::labels([$sku])[$sku] ?? $sku;
    }

    /**
     * Etiquetas «Nombre (SKU)» para un LOTE de SKUs (el set visible de la página), resueltas con un único
     * WHERE IN de los que falten en caché — nunca un full-scan del catálogo ni de las líneas de envío.
     *
     * Devuelve sku→etiqueta solo para los SKUs no vacíos pedidos; la etiqueta degrada al SKU solo si no hay
     * nombre conocido. El nombre crudo de cada SKU se cachea con TTL corto (forma primitiva string, nunca el
     * objeto): bajo Octane el worker vive entre requests, así que no se memoiza en estática (fuga/staleness).
     *
     * @param  list<string>          $skus
     * @return array<string, string>
     */
    public static function labels(array $skus): array
    {
        // Normaliza: SKUs no vacíos y únicos (una etiqueta por SKU, sin repetir trabajo).
        $wanted = [];
        foreach ($skus as $sku) {
            $sku = trim($sku);
            if ($sku !== '') {
                $wanted[$sku] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        // Nombre crudo por SKU desde caché; los que falten se resuelven en UN solo WHERE IN del set faltante.
        // Las claves de un array con SKU numérico se castean a int en PHP: se normaliza a string para que el
        // WHERE IN compare contra la columna de texto y las etiquetas tengan clave string.
        $skuList = array_map(strval(...), array_keys($wanted));

        // Caché de 2 niveles (memo por-request + Valkey con TTL): nunca una estática que fugue bajo Octane.
        $cache = app(NameCache::class);

        $names = [];
        $missing = [];
        foreach ($skuList as $sku) {
            $cached = $cache->cachedString(self::CACHE_PREFIX.$sku);
            if ($cached !== null) {
                $names[$sku] = $cached;
            } else {
                $missing[] = $sku;
            }
        }

        if ($missing !== []) {
            $resolved = self::resolveNames($missing);
            foreach ($missing as $sku) {
                // Cachea también el "no encontrado" (cadena vacía) para no reconsultar en cada render.
                $name = $resolved[$sku] ?? '';
                $cache->putString(self::CACHE_PREFIX.$sku, $name);
                $names[$sku] = $name;
            }
        }

        $labels = [];
        foreach ($skuList as $sku) {
            $name = $names[$sku] ?? '';
            $labels[$sku] = $name !== '' ? $name.' ('.$sku.')' : $sku;
        }

        return $labels;
    }

    /**
     * Resuelve en lote (WHERE IN del set pedido) el nombre crudo de cada SKU. Primero el respaldo (nombre con
     * que llegó en las líneas de envío) y luego el catálogo de commerce, que pisa al respaldo por ser la
     * fuente autoritativa. Lectura cross-context read-only (sin dep composer), tolerante a tabla ausente.
     *
     * @param  list<string>          $skus
     * @return array<string, string>
     */
    private static function resolveNames(array $skus): array
    {
        $map = [];

        // Respaldo: el nombre con que llegó el producto en las líneas de envío. DISTINCT para no traer una
        // fila por línea repetida del mismo SKU.
        try {
            foreach (DB::table('shipment_lines')
                ->whereIn('sku', $skus)
                ->whereNotNull('product_name')
                ->distinct()
                ->get(['sku', 'product_name']) as $row) {
                $sku = (string) $row->sku;
                $name = trim((string) $row->product_name);
                if ($sku !== '' && $name !== '') {
                    $map[$sku] = $name;
                }
            }
        } catch (Throwable) {
            // Tabla ausente en este entorno: seguimos sin respaldo.
        }

        // Catálogo de commerce (autoritativo): pisa el respaldo.
        try {
            foreach (DB::table('commerce_products')
                ->whereIn('canonical_sku', $skus)
                ->get(['canonical_sku', 'name']) as $row) {
                $sku = (string) $row->canonical_sku;
                $name = trim((string) $row->name);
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
