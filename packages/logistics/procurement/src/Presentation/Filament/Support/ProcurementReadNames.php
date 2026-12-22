<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Support;

use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Infrastructure\Cache\NameCache;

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

        return app(NameCache::class)->remember('admin:procurement:product-label:'.$sku, static function () use ($sku): string {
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
