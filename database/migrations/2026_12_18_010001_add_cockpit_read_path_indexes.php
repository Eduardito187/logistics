<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índices de LECTURA del hot-path del cockpit (ola A1, P0-1): completan la cobertura que faltaba para que el
 * command palette (⌘K, GlobalSearch) y los tableros dejen de hacer seq scan a escala. Dos clases:
 *
 * 1) GIN trigram (`pg_trgm`) para `ilike '%término%'`: el comodín a la izquierda inhabilita cualquier btree,
 *    así que a millones de filas cada tecla hace seq scan por fuente. La migración 2026_11_06_000400 ya cubrió
 *    shipments(external_id, customer_name, customer_phone), fleet_vehicles(plate), fleet_drivers(name),
 *    carriers(name), network_nodes(name), users(name, email) y commerce_orders(ship_to→customer_name). Acá se
 *    agregan SOLO las columnas que GlobalSearch busca y que aún NO tenían trigram: vin, license_number, código
 *    de nodo, y nombre y SKU canónico del producto comercial.
 * 2) btree compuestos para filtros+orden de colas/tableros donde no existía un índice que los sirviera. NO se
 *    repiten inventory_lots(warehouse_id, sku) ni carrier_trip_shipments(trip_id): ya están servidos como
 *    prefijo de un índice compuesto / de la PK existente.
 *
 * Aditiva e idempotente: `IF NOT EXISTS` en cada statement y verificación de tabla/columna antes de crear. SIN
 * `CONCURRENTLY` (no es idempotente en test ni corre en transacción). Tolerante: si no se puede instalar la
 * extensión por falta de privilegios, se omiten los trigram sin romper la migración.
 */
return new class extends Migration
{
    /**
     * Índices GIN trigram a agregar: [nombre, tabla, columna].
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private array $trigram = [
        ['idx_trgm_fleet_vehicles_vin', 'fleet_vehicles', 'vin'],
        ['idx_trgm_fleet_drivers_license_number', 'fleet_drivers', 'license_number'],
        ['idx_trgm_network_nodes_code', 'network_nodes', 'code'],
        ['idx_trgm_commerce_products_name', 'commerce_products', 'name'],
        ['idx_trgm_commerce_products_canonical_sku', 'commerce_products', 'canonical_sku'],
    ];

    /**
     * Índices btree a agregar: [nombre, tabla, columnas].
     *
     * @var list<array{0: string, 1: string, 2: list<string>}>
     */
    private array $btree = [
        ['idx_shipment_lines_sku', 'shipment_lines', ['sku']],
        ['idx_bonded_entries_status_deadline', 'bonded_entries', ['status', 'deadline']],
        ['idx_execution_deliveries_status_created_at', 'execution_deliveries', ['status', 'created_at']],
    ];

    public function up(): void
    {
        if ($this->enablePgTrgm()) {
            $this->createTrigramIndexes();
        }

        $this->createBtreeIndexes();
    }

    /**
     * Instala la extensión `pg_trgm`. Devuelve false (sin romper) si falta privilegio: se omiten los trigram,
     * la búsqueda sigue —solo más lenta— y un DBA puede habilitarla y re-ejecutar la migración.
     */
    private function enablePgTrgm(): bool
    {
        try {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Crea los índices GIN trigram que falten, saltando tablas/columnas ausentes y errores individuales. */
    private function createTrigramIndexes(): void
    {
        foreach ($this->trigram as [$name, $table, $column]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }

            try {
                DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} USING gin ({$column} gin_trgm_ops)");
            } catch (Throwable) {
                // índice individual no creado (p. ej. tipo incompatible): no rompe el resto.
            }
        }
    }

    /** Crea los índices btree compuestos que falten, saltando tablas/columnas ausentes y errores individuales. */
    private function createBtreeIndexes(): void
    {
        foreach ($this->btree as [$name, $table, $columns]) {
            if (!Schema::hasTable($table) || !$this->hasColumns($table, $columns)) {
                continue;
            }

            $cols = implode(', ', $columns);
            try {
                DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$cols})");
            } catch (Throwable) {
                // índice individual no creado: no rompe el resto.
            }
        }
    }

    public function down(): void
    {
        foreach ([...$this->trigram, ...$this->btree] as [$name]) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }

    /**
     * ¿Existen TODAS las columnas en la tabla? (guarda para no crear un índice sobre una columna ausente).
     *
     * @param list<string> $columns
     */
    private function hasColumns(string $table, array $columns): bool
    {
        foreach ($columns as $column) {
            if (!Schema::hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }
};
