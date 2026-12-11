<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore;

use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Domain\Contract\BinCapacityReader;
use Logistics\Warehouse\Domain\ValueObject\BinLoad;
use Throwable;

/**
 * Lee la carga de un bin para la invariante de capacidad (W-005/W-078): la capacidad declarada del bin
 * (columnas `max_weight_kg`/`max_volume_m3` del maestro de ubicaciones) y la carga ya ocupada, derivada del
 * inventario por ubicación cruzado con las dimensiones físicas del catálogo (commerce/catalog), en lecturas
 * acotadas por ubicación.
 *
 * TOLERANTE: la lectura del catálogo es cross-context y va en su propio try/catch; un SKU sin peso/dimensiones
 * conocidas aporta 0 a la carga (no se inventa un dato que no se tiene), igual que el slotting. Si la columna
 * de inventario aún no existe (antes de las migraciones), degrada a carga 0.
 */
final class EloquentBinCapacityReader implements BinCapacityReader
{
    public function loadFor(string $locationId): BinLoad
    {
        $location = DB::table('warehouse_locations')
            ->where('id', $locationId)
            ->first(['max_weight_kg', 'max_volume_m3']);

        $maxWeightKg = $location !== null && $location->max_weight_kg !== null ? (float) $location->max_weight_kg : null;
        $maxVolumeM3 = $location !== null && $location->max_volume_m3 !== null ? (float) $location->max_volume_m3 : null;

        // Sin capacidad declarada no hace falta calcular la carga actual: la invariante no aplica.
        if ($maxWeightKg === null && $maxVolumeM3 === null) {
            return new BinLoad(null, null, 0.0, 0.0);
        }

        [$usedWeightKg, $usedVolumeM3] = $this->usedLoad($locationId);

        return new BinLoad($maxWeightKg, $maxVolumeM3, $usedWeightKg, $usedVolumeM3);
    }

    /**
     * Peso (kg) y volumen (m³) ya ocupados en la ubicación: suma de `cantidad × medida unitaria del catálogo`
     * sobre los SKUs con stock. Degrada a (0, 0) si no hay inventario o la lectura del catálogo falla.
     *
     * @return array{0: float, 1: float}
     */
    private function usedLoad(string $locationId): array
    {
        try {
            $inv = DB::table('warehouse_location_inventory')
                ->where('location_id', $locationId)
                ->where('quantity', '>', 0)
                ->get(['sku', 'quantity']);
        } catch (Throwable) {
            return [0.0, 0.0];
        }

        if ($inv->isEmpty()) {
            return [0.0, 0.0];
        }

        /** @var array<string, int> $qtyBySku */
        $qtyBySku = [];
        foreach ($inv as $row) {
            $sku = (string) $row->sku;
            $qtyBySku[$sku] = ($qtyBySku[$sku] ?? 0) + (int) $row->quantity;
        }

        $catalog = $this->catalogDimensions(array_keys($qtyBySku));

        $usedWeightKg = 0.0;
        $usedVolumeM3 = 0.0;
        foreach ($qtyBySku as $sku => $qty) {
            $spec = $catalog[$sku] ?? null;
            if ($spec === null) {
                continue;
            }
            if ($spec['weight_kg'] !== null) {
                $usedWeightKg += $spec['weight_kg'] * $qty;
            }
            if ($spec['volume_m3'] !== null) {
                $usedVolumeM3 += $spec['volume_m3'] * $qty;
            }
        }

        return [$usedWeightKg, $usedVolumeM3];
    }

    /**
     * Peso unitario (kg) y volumen unitario (m³ = L×A×H/1e6) por SKU canónico del catálogo, en UNA consulta.
     * Lectura cross-context y TOLERANTE: mapa vacío si la tabla no existe o la consulta falla.
     *
     * @param  list<string>                                               $skus
     * @return array<string, array{weight_kg: ?float, volume_m3: ?float}>
     */
    private function catalogDimensions(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        try {
            $rows = DB::table('commerce_products')
                ->whereIn('canonical_sku', $skus)
                ->get(['canonical_sku', 'weight_kg', 'length_cm', 'width_cm', 'height_cm']);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->canonical_sku] = [
                'weight_kg' => $this->positiveFloat($row->weight_kg ?? null),
                'volume_m3' => $this->unitVolumeM3($row->length_cm ?? null, $row->width_cm ?? null, $row->height_cm ?? null),
            ];
        }

        return $map;
    }

    /**
     * Volumen unitario en m³ (L×A×H/1e6) si están las tres dimensiones (cm); null si falta alguna.
     */
    private function unitVolumeM3(mixed $lengthCm, mixed $widthCm, mixed $heightCm): ?float
    {
        $l = $this->positiveFloat($lengthCm);
        $w = $this->positiveFloat($widthCm);
        $h = $this->positiveFloat($heightCm);
        if ($l === null || $w === null || $h === null) {
            return null;
        }

        return $l * $w * $h / 1_000_000;
    }

    /**
     * Convierte un valor de columna decimal (string/num) a float > 0, o null si no es un número positivo.
     */
    private function positiveFloat(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } elseif (is_string($value) && is_numeric($value)) {
            $number = (float) $value;
        } else {
            return null;
        }

        return $number > 0.0 ? $number : null;
    }
}
