<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Lectura CROSS-CONTEXT tolerante del catálogo (commerce/catalog) para el fallback de imagen de producto.
 *
 * Cuando la línea del envío no trae `product_image_url` (p. ej. un envío ingresado por SAP, que no manda la
 * imagen en la línea), la imagen se resuelve LEYENDO el catálogo por `canonical_sku`. Es una lectura de solo
 * lectura, en lote (whereIn) y sin acoplar al dominio del catálogo: habla con la tabla `commerce_products`
 * por el query builder, igual que el gemelo 3D. Si la tabla/columna no existe (el catálogo no está montado)
 * degrada a vacío sin romper: la imagen simplemente queda null (es dato, no error).
 *
 * La imagen PRIMARIA es la de menor `position` en el JSON `media` del producto ({path, alt, position}).
 */
final readonly class CatalogProductImageReader
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    /**
     * Imagen primaria del catálogo por SKU, para los SKUs dados. Devuelve solo los que tienen imagen.
     *
     * @param  list<string>          $skus
     * @return array<string, string> canonical_sku → ruta de la imagen primaria
     */
    public function imagesBySku(array $skus): array
    {
        $wanted = array_values(array_unique(array_filter(
            array_map(static fn (string $sku): string => trim($sku), $skus),
            static fn (string $sku): bool => $sku !== '',
        )));
        if ($wanted === []) {
            return [];
        }

        try {
            $rows = $this->connection->table('commerce_products')
                ->whereIn('canonical_sku', $wanted)
                ->get(['canonical_sku', 'media']);
        } catch (Throwable) {
            // El catálogo no está montado (tabla/columna ausente) u otro fallo de lectura: sin fallback.
            return [];
        }

        $images = [];
        foreach ($rows as $row) {
            $sku = isset($row->canonical_sku) ? trim((string) $row->canonical_sku) : '';
            if ($sku === '') {
                continue;
            }

            $path = self::primaryImagePath($row->media ?? null);
            if ($path !== null) {
                $images[$sku] = $path;
            }
        }

        return $images;
    }

    /**
     * Ruta de la imagen primaria (menor `position`) del JSON `media`. Tolera el valor como string JSON (lo
     * normal desde el query builder en PostgreSQL) o ya como array. Null si no hay medios utilizables.
     */
    private static function primaryImagePath(mixed $media): ?string
    {
        if (is_string($media)) {
            $decoded = json_decode($media, true);
            $media = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($media) || $media === []) {
            return null;
        }

        $bestPath = null;
        $bestPosition = null;
        foreach ($media as $asset) {
            if (!is_array($asset) || !isset($asset['path'])) {
                continue;
            }
            $path = trim((string) $asset['path']);
            if ($path === '') {
                continue;
            }
            $position = isset($asset['position']) && is_numeric($asset['position']) ? (int) $asset['position'] : 0;
            if ($bestPosition === null || $position < $bestPosition) {
                $bestPosition = $position;
                $bestPath = $path;
            }
        }

        return $bestPath;
    }
}
