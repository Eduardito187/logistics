<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Inteligencia DERIVADA de salud del almacén, leída de los read models reales del WMS (ubicaciones,
 * inventario por ubicación, movimientos, conteos cíclicos y mapeo de códigos). Devuelve SOLO primitivos
 * (array), nunca objetos de dominio, y es TOLERANTE: si una tabla aún no existe o una consulta falla, cada
 * métrica degrada a un valor neutro en vez de romper la pantalla o el comando.
 *
 * Es la fuente única de las métricas tanto del cockpit de almacén (Presentation) como del comando de
 * observabilidad `warehouse:health` (Console): así la pantalla y la alarma miden EXACTAMENTE lo mismo.
 *
 * Todas las consultas van parametrizadas por `node_id` (sin interpolar valores de usuario) y se apoyan en
 * los índices de las tablas. El tiempo se mide con el reloj de PostgreSQL (`now()`), no el de PHP, para no
 * mezclar zonas horarias de `timestamptz` (memoria eloquent-timestamptz-offset). Solo PostgreSQL. No usa
 * estáticas memoizadoras (fuga bajo Octane).
 *
 * GOTCHA de unidades (memoria warehouse-truck-3d-visualization): la capacidad del bin (`max_volume_m3`)
 * está en METROS cúbicos y las dimensiones del catálogo en CENTÍMETROS; la ocupación sobre capacidad
 * convierte cm→m antes de comparar.
 */
final class WarehouseHealthReport
{
    /** Tope de bins con capacidad configurada que se evalúan por volumen (acota el cálculo a escala). */
    private const int CAPACITY_BIN_CAP = 5000;

    /**
     * Métricas de salud del almacén. Con `$nodeId` null agrega TODOS los nodos (vista del comando global);
     * con un nodo concreto, solo ese (vista del cockpit). `$discrepancyThreshold` es la diferencia absoluta
     * de conteo a partir de la cual (estrictamente mayor) un conteo cíclico cuenta como discrepancia.
     *
     * @return array{
     *     total_bins: int,
     *     active_bins: int,
     *     inactive_bins: int,
     *     occupied_bins: int,
     *     occupancy_pct: float,
     *     bins_without_geometry: int,
     *     skus_on_hand: int,
     *     skus_without_barcode: int,
     *     reserved_units: int,
     *     bins_with_reservations: int,
     *     dangling_reservations: int,
     *     over_capacity_bins: int,
     *     avg_stock_age_days: float,
     *     count_discrepancies: int,
     * }
     */
    public function metrics(?string $nodeId = null, int $discrepancyThreshold = 5): array
    {
        $totalBins = $this->count('warehouse_locations', $nodeId);
        $activeBins = $this->count('warehouse_locations', $nodeId, static fn (Builder $q): Builder => $q->where('active', true));
        $occupiedBins = $this->occupiedBins($nodeId);

        return [
            'total_bins' => $totalBins,
            'active_bins' => $activeBins,
            'inactive_bins' => max(0, $totalBins - $activeBins),
            'occupied_bins' => $occupiedBins,
            'occupancy_pct' => $activeBins > 0 ? round($occupiedBins / $activeBins * 100, 1) : 0.0,
            'bins_without_geometry' => $this->binsWithoutGeometry($nodeId),
            'skus_on_hand' => $this->skusOnHand($nodeId),
            'skus_without_barcode' => $this->skusWithoutBarcode($nodeId),
            'reserved_units' => $this->reservedUnits($nodeId),
            'bins_with_reservations' => $this->binsWithReservations($nodeId),
            'dangling_reservations' => $this->danglingReservations($nodeId),
            'over_capacity_bins' => $this->overCapacityBins($nodeId),
            'avg_stock_age_days' => $this->averageStockAgeDays($nodeId),
            'count_discrepancies' => $this->countDiscrepancies($nodeId, max(0, $discrepancyThreshold)),
        ];
    }

    /**
     * Conteo genérico de filas de una tabla, con filtro opcional de nodo y un refinamiento opcional.
     *
     * @param (callable(Builder): Builder)|null $refine
     */
    private function count(string $table, ?string $nodeId, ?callable $refine = null): int
    {
        try {
            $query = DB::table($table);
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }
            if ($refine !== null) {
                $query = $refine($query);
            }

            return $query->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /** Bins con al menos una unidad en stock (ubicaciones distintas con inventario > 0). */
    private function occupiedBins(?string $nodeId): int
    {
        try {
            $query = DB::table('warehouse_location_inventory')->where('quantity', '>', 0);
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }

            return $query->distinct()->count('location_id');
        } catch (Throwable) {
            return 0;
        }
    }

    /** Ubicaciones ACTIVAS sin geometría cargada (sin posición x/y/z): no se dibujan en el gemelo 3D. */
    private function binsWithoutGeometry(?string $nodeId): int
    {
        return $this->count('warehouse_locations', $nodeId, static fn (Builder $q): Builder => $q
            ->where('active', true)
            ->where(static fn (Builder $w): Builder => $w->whereNull('pos_x')->orWhereNull('pos_y')->orWhereNull('pos_z')));
    }

    /** SKUs distintos con stock vigente (> 0). */
    private function skusOnHand(?string $nodeId): int
    {
        try {
            $query = DB::table('warehouse_location_inventory')->where('quantity', '>', 0);
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }

            return $query->distinct()->count('sku');
        } catch (Throwable) {
            return 0;
        }
    }

    /** SKUs con stock vigente que NO tienen ningún código de barras mapeado (no se pueden escanear). */
    private function skusWithoutBarcode(?string $nodeId): int
    {
        try {
            $query = DB::table('warehouse_location_inventory AS inv')
                ->where('inv.quantity', '>', 0)
                ->whereNotExists(static fn (Builder $sub): Builder => $sub
                    ->from('warehouse_product_barcodes AS b')
                    ->whereColumn('b.sku', 'inv.sku')
                    ->selectRaw('1'))
                ->distinct();
            if ($nodeId !== null) {
                $query->where('inv.node_id', $nodeId);
            }

            return $query->count('inv.sku');
        } catch (Throwable) {
            return 0;
        }
    }

    /** Unidades totales reservadas por picks en curso (reservas vivas). */
    private function reservedUnits(?string $nodeId): int
    {
        try {
            $query = DB::table('warehouse_location_inventory')->where('reserved', '>', 0);
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }

            return (int) $query->sum('reserved');
        } catch (Throwable) {
            return 0;
        }
    }

    /** Bins con al menos una reserva viva. */
    private function binsWithReservations(?string $nodeId): int
    {
        return $this->count('warehouse_location_inventory', $nodeId, static fn (Builder $q): Builder => $q->where('reserved', '>', 0));
    }

    /**
     * Reservas COLGADAS: filas cuyo reservado supera la cantidad vigente (reserva que ya no se puede
     * satisfacer desde el estante). Es el mejor proxy sin tabla de reservas con marca de tiempo: una reserva
     * sana nunca excede el stock; una colgada quedó sin confirmar ni liberar tras bajar el stock. Señala una
     * reserva que un almacenero debe liberar a mano.
     */
    private function danglingReservations(?string $nodeId): int
    {
        return $this->count('warehouse_location_inventory', $nodeId, static fn (Builder $q): Builder => $q->whereColumn('reserved', '>', 'quantity'));
    }

    /**
     * Discrepancias de conteo: conteos cíclicos cuya diferencia absoluta supera el umbral, en los últimos
     * 30 días (ventana acotada y relevante para la operación del día).
     */
    private function countDiscrepancies(?string $nodeId, int $threshold): int
    {
        try {
            $query = DB::table('warehouse_cycle_counts')
                ->whereRaw('ABS(delta) > ?', [$threshold])
                ->whereRaw("counted_at >= now() - interval '30 days'");
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }

            return $query->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Antigüedad media (días) del stock vigente: promedio, por cada par (ubicación, SKU) con stock > 0, de
     * los días transcurridos desde su PRIMER ingreso al ledger. Aproxima el envejecimiento FIFO sin
     * reconstruirlo fila a fila; una sola consulta agregada en PostgreSQL. 0.0 si no hay stock.
     */
    private function averageStockAgeDays(?string $nodeId): float
    {
        try {
            // El filtro de nodo aplica al ledger (m); inv ya queda acotado por el join a esas ubicaciones.
            $nodeFilter = $nodeId !== null ? 'AND m.node_id = ?' : '';
            $bindings = $nodeId !== null ? [$nodeId] : [];

            $sql = 'SELECT AVG(EXTRACT(EPOCH FROM (now() - t.first_in)) / 86400.0) AS avg_days FROM ('
                .'SELECT m.location_id, m.sku, MIN(m.occurred_at) AS first_in '
                .'FROM warehouse_stock_movements m '
                .'JOIN warehouse_location_inventory inv '
                .'ON inv.location_id = m.location_id AND inv.sku = m.sku '
                ."WHERE inv.quantity > 0 AND m.delta > 0 {$nodeFilter} "
                .'GROUP BY m.location_id, m.sku) t';

            /** @var object{avg_days: mixed}|null $row */
            $row = DB::selectOne($sql, $bindings);
            if ($row === null || $row->avg_days === null) {
                return 0.0;
            }

            return round((float) $row->avg_days, 1);
        } catch (Throwable) {
            return 0.0;
        }
    }

    /**
     * Bins SOBRE capacidad por volumen: ubicaciones con `max_volume_m3` definido cuyo volumen usado
     * (Σ cantidad × volumen del producto, cm→m) supera ese máximo. Acota el trabajo a los bins que SÍ tienen
     * capacidad configurada (normalmente pocos) y lee las dimensiones del catálogo en una sola consulta
     * batcheada y TOLERANTE (si el catálogo no está, no se puede afirmar exceso → 0). Los SKU sin dimensiones
     * en el catálogo no suman volumen (no se inventa un dato que no se tiene).
     */
    private function overCapacityBins(?string $nodeId): int
    {
        try {
            $capacityQuery = DB::table('warehouse_locations')->whereNotNull('max_volume_m3');
            if ($nodeId !== null) {
                $capacityQuery->where('node_id', $nodeId);
            }
            $capacityRows = $capacityQuery->limit(self::CAPACITY_BIN_CAP)->get(['id', 'max_volume_m3']);
            if ($capacityRows->isEmpty()) {
                return 0;
            }

            /** @var array<string, float> $capacityByLocation */
            $capacityByLocation = [];
            foreach ($capacityRows as $row) {
                $capacityByLocation[(string) $row->id] = (float) $row->max_volume_m3;
            }

            $invRows = DB::table('warehouse_location_inventory')
                ->whereIn('location_id', array_keys($capacityByLocation))
                ->where('quantity', '>', 0)
                ->get(['location_id', 'sku', 'quantity']);
            if ($invRows->isEmpty()) {
                return 0;
            }

            /** @var array<string, true> $skuSet */
            $skuSet = [];
            foreach ($invRows as $row) {
                $skuSet[(string) $row->sku] = true;
            }
            $volumeBySku = $this->catalogUnitVolumeM3(array_keys($skuSet));
            if ($volumeBySku === []) {
                return 0;
            }

            /** @var array<string, float> $usedByLocation */
            $usedByLocation = [];
            foreach ($invRows as $row) {
                $unitVolume = $volumeBySku[(string) $row->sku] ?? null;
                if ($unitVolume === null) {
                    continue;
                }
                $locationId = (string) $row->location_id;
                $usedByLocation[$locationId] = ($usedByLocation[$locationId] ?? 0.0) + $unitVolume * (int) $row->quantity;
            }

            $over = 0;
            foreach ($usedByLocation as $locationId => $usedVolume) {
                if ($usedVolume > ($capacityByLocation[$locationId] ?? INF)) {
                    $over++;
                }
            }

            return $over;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Volumen unitario (m³) por SKU leído del catálogo (commerce_products, dimensiones en cm), en una sola
     * consulta batcheada y tolerante. cm→m: (l/100)·(w/100)·(h/100). Omite SKU sin las tres dimensiones.
     *
     * @param  list<string>         $skus
     * @return array<string, float>
     */
    private function catalogUnitVolumeM3(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        try {
            $rows = DB::table('commerce_products')
                ->whereIn('canonical_sku', $skus)
                ->get(['canonical_sku', 'length_cm', 'width_cm', 'height_cm']);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            if ($row->length_cm === null || $row->width_cm === null || $row->height_cm === null) {
                continue;
            }
            $map[(string) $row->canonical_sku] = ((float) $row->length_cm / 100)
                * ((float) $row->width_cm / 100)
                * ((float) $row->height_cm / 100);
        }

        return $map;
    }
}
