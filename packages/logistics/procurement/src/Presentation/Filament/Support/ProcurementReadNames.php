<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Support;

use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Illuminate\Support\Facades\Cache;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Resuelve NOMBRES legibles para la capa Filament de compras (NUNCA "bulto" ni vacío): etiqueta de producto
 * del catálogo por SKU.
 *
 * La resolución por línea se cachea por SKU (TTL corto) para evitar el N+1 al pintar infolists de órdenes con
 * muchas líneas (I-053, P1-12), igual que hace Aduanas. Nunca se memoiza en estática (fuga bajo Octane). Si
 * el catálogo no está disponible o el SKU no resuelve, cae al propio SKU.
 */
final class ProcurementReadNames
{
    /** Vida del caché de la etiqueta de producto (segundos); el nombre del catálogo casi no cambia. */
    private const CACHE_TTL_SECONDS = 60;

    /**
     * Etiqueta legible de un producto: "Nombre · SKU". Enriquece por el catálogo (QueryBus) y cachea el
     * resultado por SKU. Si no resuelve, cae al SKU. NUNCA muestra "bulto" ni vacío.
     */
    public static function productLabel(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return __('Product');
        }

        return Cache::remember('admin:procurement:product-label:'.$sku, self::CACHE_TTL_SECONDS, static function () use ($sku): string {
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
