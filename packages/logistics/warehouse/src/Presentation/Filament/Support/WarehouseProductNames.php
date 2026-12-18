<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve un nombre de producto legible por SKU para la capa Filament de Warehouse, cumpliendo la regla de
 * etiquetado: un producto NUNCA se muestra solo como SKU — siempre «Nombre (SKU)».
 *
 * El warehouse es SKU-céntrico y no tiene maestro de productos propio; el nombre se lee, en SOLO lectura y
 * tolerante, del nombre denormalizado en las líneas de envío (`shipment_lines.product_name`) por el query
 * builder (sin acoplar el Eloquent de shipments). Degrada al propio SKU si no hay nombre. Se cachea la forma
 * primitiva (string) con TTL corto; nunca se memoiza en estática (fuga bajo Octane).
 *
 * Para una página/lista se resuelve EN LOTE con `labels()` (un solo WHERE IN del set faltante), nunca un
 * WHERE por SKU en bucle (N+1) ni un full-scan de la tabla.
 */
final class WarehouseProductNames
{
    /** Vida del caché del nombre (segundos). */
    private const int CACHE_TTL_SECONDS = 120;

    /** Prefijo de la clave de caché del nombre crudo de UN sku. */
    private const string CACHE_PREFIX = 'admin:product-name:warehouse:';

    /**
     * Etiqueta «Nombre (SKU)» de un producto, o solo el SKU si no hay nombre conocido.
     */
    public static function label(?string $sku): string
    {
        $sku = $sku !== null ? trim($sku) : '';
        if ($sku === '') {
            return __('Unknown product');
        }

        return self::labels([$sku])[$sku] ?? $sku;
    }

    /**
     * Etiquetas «Nombre (SKU)» para un LOTE de SKUs (el set visible de la página), resueltas con un único
     * WHERE IN de los que falten en caché — nunca un full-scan ni un WHERE por SKU en bucle.
     *
     * Devuelve sku→etiqueta solo para los SKUs no vacíos pedidos; degrada al SKU solo si no hay nombre.
     *
     * @param  list<string>          $skus
     * @return array<string, string>
     */
    public static function labels(array $skus): array
    {
        // Normaliza: SKUs no vacíos y únicos.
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

        $names = [];
        $missing = [];
        foreach ($skuList as $sku) {
            $cached = Cache::get(self::CACHE_PREFIX.$sku);
            if (is_string($cached)) {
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
                Cache::put(self::CACHE_PREFIX.$sku, $name, self::CACHE_TTL_SECONDS);
                $names[$sku] = $name;
            }
        }

        $labels = [];
        foreach ($skuList as $sku) {
            $name = $names[$sku] ?? '';
            $labels[$sku] = $name !== '' && $name !== $sku ? "{$name} ({$sku})" : $sku;
        }

        return $labels;
    }

    /**
     * Resuelve en lote (WHERE IN del set pedido) el nombre crudo de cada SKU desde las líneas de envío.
     * Lectura read-only tolerante: devuelve mapa vacío si la tabla no existe.
     *
     * @param  list<string>          $skus
     * @return array<string, string>
     */
    private static function resolveNames(array $skus): array
    {
        $map = [];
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
        } catch (\Throwable) {
            return [];
        }

        return $map;
    }
}
