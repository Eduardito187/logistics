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
 */
final class WarehouseProductNames
{
    /** Vida del caché del nombre (segundos). */
    private const int CACHE_TTL_SECONDS = 120;

    /**
     * Etiqueta «Nombre (SKU)» de un producto, o solo el SKU si no hay nombre conocido.
     */
    public static function label(?string $sku): string
    {
        $sku = $sku !== null ? trim($sku) : '';
        if ($sku === '') {
            return __('Unknown product');
        }

        $name = self::nameFor($sku);

        return $name !== '' && $name !== $sku ? "{$name} ({$sku})" : $sku;
    }

    /**
     * Nombre del producto para un SKU, o cadena vacía si no se conoce.
     */
    private static function nameFor(string $sku): string
    {
        $key = 'admin:product-name:warehouse:'.$sku;

        return Cache::remember($key, self::CACHE_TTL_SECONDS, static function () use ($sku): string {
            try {
                $name = DB::table('shipment_lines')
                    ->where('sku', $sku)
                    ->whereNotNull('product_name')
                    ->value('product_name');
            } catch (\Throwable) {
                return '';
            }

            return is_string($name) ? trim($name) : '';
        });
    }
}
